<?php

namespace App\Traits\Modify;

use Illuminate\Support\Facades\DB;

use App\Helpers\Arrays;

use App\Library\Grammatic;

use App\Models\Dict\Dialect;
use App\Models\Dict\Gramset;
use App\Models\Dict\Lang;
use App\Models\Dict\Lemma;
use App\Models\Dict\LemmaBase;
use App\Models\Dict\LemmaFeature;
use App\Models\Dict\LemmaWordform;
use App\Models\Dict\Phonetic;
use App\Models\Dict\ReverseLemma;
use App\Models\Dict\Wordform;

/**
 * @mixin \App\Models\Dict\Lemma
 */
trait LemmaModify
{
    public function updateLemma(array $data, $updateTextWordformLinks = true)
    {
        list($new_lemma, $wordforms_list, $stem, $affix, $gramset_wordforms, $stems)
            = Grammatic::parseLemmaField($data);
        $lang_id = (int)$data['lang_id'];
        $this->lang_id = $lang_id;
        $this->lemma = $new_lemma;
        $this->lemma_for_search = Grammatic::changeLetters($new_lemma, $lang_id);
        $this->pos_id = (int)$data['pos_id'] ? (int)$data['pos_id'] : NULL;
        $this->is_norm = empty($data['is_norm']) || $data['is_norm'] != 1 ? 0 : 1;
        $this->updated_at = date('Y-m-d H:i:s');
        $this->save();

        $this->storeAddition($wordforms_list, $stem, $affix, $gramset_wordforms, $data, $data['wordform_dialect_id'] ?? null, $stems, $updateTextWordformLinks);

        $this->storePhrase(isset($data['phrase']) ? $data['phrase'] : null);
    }

    public function storeAddition($wordforms, $stem, $affix, $gramset_wordforms, $features, $dialect_id, $stems, $updateTextWordformLinks = true)
    {
        LemmaFeature::store($this->id, $features);

        if (!$dialect_id) {
            $dialects = $this->dialectIds();
            $dialect_id = $dialects[0] ?? null;
        }
        $stems = $this->updateBases($stems, $dialect_id);
        if ($this->features && !$this->features->without_gram && !$gramset_wordforms && $stems) {
            $gramset_wordforms = Grammatic::wordformsByStems($this->lang_id, $this->pos_id, null, Grammatic::nameNumFromNumberField($this->features->number ?? null), $stems, $this->features->reflexive ?? null);
        }
        $this->storeReverseLemma($stem, $affix);

        $this->storeVariants($features['variants'] ?? []);
        $this->updatePhonetics($features['phonetics'] ?? []);
        $this->storePhonetics($features['new_phonetics'] ?? []);

        $this->storeWordformsFromSet($gramset_wordforms, $dialect_id);
        $this->createDictionaryWordforms($wordforms, isset($features['number']) ? $features['number'] : NULL, $dialect_id);
        $this->updateWordformTotal();
        if ($updateTextWordformLinks) {
            $this->updateTextWordformLinks();
        }
    }

    public function storePhrase($lemmas)
    {
        $this->phraseLemmas()->detach();
        if ($lemmas) {
            $this->phraseLemmas()->attach($lemmas);
        }
    }

    public function updateBases($stems = null, $dialect_id = null)
    {
        if (!$dialect_id) {
            $dialect_id = Lang::mainDialectByID($this->lang_id);
        }
        if (!$dialect_id) {
            return;
        }
        if ($stems) {
            LemmaBase::updateStemsFromSet($this->id, $stems, $dialect_id);
        } else {
            return LemmaBase::updateStemsFromDB($this, $dialect_id);
        }
    }

    public function storeReverseLemma($stem = NULL, $affix = NULL)
    {
        $reverse_lemma = ReverseLemma::find($this->id);
        //dd($stem, $affix);
        //dd($reverse_lemma);
        if ($reverse_lemma) {
            $reverse = $this->reverse();
            if (!$stem && !$affix) {
                list($stem, $affix) = $this->extractStem();
            }

            $reverse_lemma->reverse_lemma = $reverse;
            $reverse_lemma->lang_id = $this->lang_id;
            $reverse_lemma->stem = $stem;
            $reverse_lemma->affix = $affix;

            $reverse_lemma->save();
        } else {
            $this->createReverseLemma($stem, $affix);
        }
    }

    public function storeVariants($lemmas)
    {
        $this->variants()->detach();
        if (!sizeof($lemmas)) {
            return;
        }
        $this->variants()->attach($lemmas);
        foreach ($this->variants as $lemma) {
            $back_link = $lemma->variants()->where('lemma2_id', $this->id)->first();
            if (!$back_link) {
                $lemma->variants()->attach($this->id);
            }
        }
    }

    public function updatePhonetics($phonetics)
    {
        foreach ($phonetics as $phonetic_id => $phonetic_info) {
            $phonetic = $this->phonetics()->whereId($phonetic_id)->first();
            if (!$phonetic_info['phonetic']) {
                $phonetic->remove();
                continue;
            }
            $phonetic->phonetic = $phonetic_info['phonetic'];
            $phonetic->places()->sync($phonetic_info['places']);
            $dialects = [];
            foreach ($phonetic->places as $place) {
                $dialects = array_merge($dialects, $place->dialects()->pluck('id')->toArray());
            }
            $phonetic->dialects()->sync(array_unique($dialects));
            $phonetic->save();
        }
    }

    public function storePhonetics($phonetics)
    {
        foreach ($phonetics as $phonetic_id => $phonetic_info) {
            if (!$phonetic_info['phonetic']) {
                continue;
            }
            $phonetic = Phonetic::create(['lemma_id' => $this->id, 'phonetic' => $phonetic_info['phonetic']]);
            $phonetic->places()->sync($phonetic_info['places']);
            $dialects = [];
            foreach ($phonetic->places as $place) {
                $dialects = array_merge($dialects, $place->dialects()->pluck('id')->toArray());
            }
            $phonetic->dialects()->sync(array_unique($dialects));
            $phonetic->save();
        }
    }

    public function storeWordformsFromSet($wordforms, $dialect_id = null)
    {
        if (!$wordforms || !sizeof($wordforms)) {
            return;
        }

        if (!$dialect_id) {
            $dialect_id = Lang::mainDialectByID($this->lang_id);
        }

        // Один запрос вместо N: тянем все существующие пары gramset_id/wordform сразу
        $rows = DB::connection('mysql')->table('lemma_wordform')
            ->join('wordforms', 'wordforms.id', '=', 'lemma_wordform.wordform_id')
            ->where('lemma_wordform.lemma_id', $this->id)
            ->where('lemma_wordform.dialect_id', $dialect_id)
            ->whereIn('lemma_wordform.gramset_id', array_keys($wordforms))
            ->select('lemma_wordform.gramset_id', 'wordforms.wordform')
            ->get();

        $existing = [];
        foreach ($rows as $row) {
            $existing[$row->gramset_id][] = $row->wordform;
        }

        DB::connection('mysql')->transaction(function () use ($wordforms, $dialect_id, &$existing) {
            foreach ($wordforms as $gramset_id => $wordform) {
                $trim_words = trim((string) $wordform);
                if ($trim_words === '') {
                    continue;
                }

                if (!isset($existing[$gramset_id])) {
                    $existing[$gramset_id] = [];
                }

                foreach (preg_split("/[\/,]/", $trim_words) as $word) {
                    $word = trim($word);
                    if ($word === '' || in_array($word, $existing[$gramset_id], true)) {
                        continue;
                    }
                    $this->addWordform($word, $gramset_id, $dialect_id);
                    $existing[$gramset_id][] = $word;
                }
            }
        });
    }

    public function createDictionaryWordforms($wordforms, $number = NULL, $dialect_id = NULL)
    {
        //dd($request->wordforms);        
        if (!isset($wordforms)) {
            return;
        }

        $wordform_list = preg_split("/\s*[,;\s]\s*/", $wordforms);
        if (!$wordform_list || sizeof($wordform_list) < 2) {
            return;
        }

        $wordform_list[3] = $this->lemma;

        $gramsets = Gramset::dictionaryGramsets($this->pos_id, $number, $this->lang_id);
        if ($gramsets == NULL) {
            return;
        }

        if ($dialect_id) {
            $dialect = Dialect::find($dialect_id);
        }
        if (!$dialect) {
            $dialect = $this->firstDialect();
        }
        if (!$dialect) {
            return;
        }

        foreach ($gramsets as $key => $gramset_id) {
            if (isset($wordform_list[$key])) {
                $this->addWordforms($wordform_list[$key], $gramset_id, $dialect->id);
            }
        }
    }

    /**
     * Update text-wordform links or creating new links for all word forms
     *
     * @return NULL
     */
    public function updateTextWordformLinks()
    {
        $lang_id = $this->lang_id;

        if ($this->wordforms->isEmpty()) {
            return;
        }

        $searchMap = [];
        foreach ($this->wordforms as $wordform_obj) {
            $wordform_obj->trimWord();
            $search = Grammatic::changeLetters($wordform_obj->wordform, $lang_id);
            $searchMap[$search][] = $wordform_obj;
        }

        $searchStrings = array_keys($searchMap);
        $allWords = DB::connection('mysql')->table('words')
            ->join('texts', 'texts.id', '=', 'words.text_id')
            ->where('texts.lang_id', $lang_id)
            ->whereIn('words.word', $searchStrings)
            ->select('words.word', 'words.text_id', 'words.w_id', 'words.id as word_id')
            ->get();

        $wordsByString = [];
        foreach ($allWords as $row) {
            $wordsByString[$row->word][] = $row;
        }

        $wordformIds = $this->wordforms->pluck('id')->all();
        $existing = DB::connection('mysql')->table('text_wordform')
            ->whereIn('wordform_id', $wordformIds)
            ->select('wordform_id', 'gramset_id')
            ->distinct()
            ->get();

        $existingKeys = [];
        foreach ($existing as $row) {
            $existingKeys[$row->wordform_id . '_' . $row->gramset_id] = true;
        }

        DB::connection('mysql')->transaction(function () use ($searchMap, $wordsByString, $existingKeys, $lang_id) {
            foreach ($searchMap as $search => $wordform_objs) {
                $words = isset($wordsByString[$search]) ? $wordsByString[$search] : null;

                foreach ($wordform_objs as $wordform_obj) {
                    $key = $wordform_obj->id . '_' . $wordform_obj->pivot->gramset_id;
                    if (isset($existingKeys[$key])) {
                        $wordform_obj->updateTextLinks($words, $lang_id);
                    } else {
                        $wordform_obj->addTextLinks($words, $lang_id);
                    }
                }
            }
        });
    }

    public function createReverseLemma($stem = NULL, $affix = NULL)
    {
        $reverse_lemma = $this->reverse();
        //print "<p>".$reverse_lemma.', '.$this->id; 
        if (!$stem && !$affix) {
            list($stem, $affix) = $this->extractStem();
        }

        $this->reverseLemma = ReverseLemma::create([
            'id' => $this->id,
            'reverse_lemma' => $reverse_lemma,
            'lang_id' => $this->lang_id,
            'stem' => $stem,
            'affix' => $affix
        ]);
    }

    public function addWordforms($words, $gramset_id, $dialect_id)
    {
        $trim_words = trim($words);
        if (!$trim_words) {
            return;
        }

        foreach (preg_split("/[\/,]/", $trim_words) as $word) {
            $this->addWordform($word, $gramset_id, $dialect_id);
        }
    }

    public function addWordform($word, $gramset_id, $dialect_id)
    {
        $trim_word = Grammatic::toRightForm($word);
        if (!$trim_word) {
            return;
        }

        $wordform_obj = Wordform::findOrCreate($trim_word);
        //TODO: лишнее поле, удалить        
        $search_form = Grammatic::toSearchForm($trim_word);
        if ($wordform_obj->wordform_for_search !== $search_form) {
            $wordform_obj->wordform_for_search = $search_form;
            $wordform_obj->save();
        }

        $affix = $gramset_id ? $this->affixForWordform($wordform_obj->wordform) : NULL;

        $this->addWordformGramsetDialect($wordform_obj, $gramset_id, $dialect_id, $affix);
    }

    public function addWordformGramsetDialect($wordform_obj, $gramset_id, $dialect_id, $affix)
    {
        // Чистим "неопределённые" связи (gramset_id/dialect_id = NULL) для этой пары lemma/wordform
        DB::connection('mysql')->table('lemma_wordform')
            ->where('lemma_id', $this->id)
            ->where('wordform_id', $wordform_obj->id)
            ->whereNull('dialect_id')
            ->whereNull('gramset_id')
            ->delete();

        $wordform_for_search = Grammatic::changeLetters($wordform_obj->wordform, $this->lang_id);

        // Настоящий bulk-safe upsert через сырой SQL,
        // т.к. Query Builder в Laravel 5.2 не поддерживает upsert()
        DB::connection('mysql')->statement(
            "INSERT INTO lemma_wordform
                (lemma_id, wordform_id, gramset_id, dialect_id, affix, lang_id, wordform_for_search)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                affix = VALUES(affix),
                lang_id = VALUES(lang_id),
                wordform_for_search = VALUES(wordform_for_search)",
            [
                $this->id,
                $wordform_obj->id,
                $gramset_id,
                $dialect_id,
                $affix,
                $this->lang_id,
                $wordform_for_search,
            ]
        );
    }

    /**
     * Add wordform found in the text with gramset_id and set of dialects
     * 
     * @param String $word 
     * @param Int $gramset_id
     * @param Array $dialects
     * @param Int $text_id
     * @param Int $w_id
     */
    public function addWordformFromText($word, $gramset_id, $dialects, $text_id, $w_id)
    {
        if (!$word || !$this->pos || !$this->pos->isChangeable()) {
            return;
        }
        $wordform = Wordform::findOrCreate($word);
        $wordform->updateTextWordformLinks($text_id, $w_id, $gramset_id);

        $affix = $gramset_id ? $this->affixForWordform($wordform->wordform) : NULL;

        if (!sizeof($dialects)) {
            $dialects[0] = NULL;
        }
        foreach ($dialects as $dialect_id) {
            $this->addWordformGramsetDialect($wordform, $gramset_id, $dialect_id,  $affix);
        }
        $this->updateWordformTotal();
        $wordform->updateMeaningTextLinks($this);
    }

    public function updateMeaningTextLinks()
    {
        $db = DB::connection('mysql');

        $temporary_tables = [
            'tmp_mt_candidates',
            'tmp_mt_removed_positive',
            'tmp_mt_blocked',
        ];

        foreach ($temporary_tables as $table) {
            $db->statement('DROP TEMPORARY TABLE IF EXISTS ' . $table);
        }

        try {
            $result = $db->transaction(function () use ($db) {
                $lemma = $db->table('lemmas')
                    ->where('id', $this->id)
                    ->lockForUpdate()
                    ->first();

                if (!$lemma) {
                    throw new \RuntimeException('Лемма не найдена.');
                }

                $meaning_ids = $db->table('meanings')
                    ->where('lemma_id', $this->id)
                    ->lists('id');

                $result = [
                    'deleted' => 0,
                    'reset' => 0,
                    'updated' => 0,
                    'inserted' => 0,
                ];

                if (!$meaning_ids) {
                    return $result;
                }

                $forms = [(string) $lemma->lemma_for_search];

                $wordforms = $db->table('lemma_wordform')
                    ->where('lemma_id', $this->id)
                    ->lists('wordform_for_search');

                foreach ($wordforms as $wordform) {
                    $forms[] = (string) $wordform;
                }

                $forms = array_values(array_unique(array_filter($forms, function ($form) {
                    return $form !== '';
                })));

                if (!$forms) {
                    throw new \RuntimeException('Нет поисковых форм: пересчёт meaning_text отменён.');
                }

                $meaning_placeholders = implode(',', array_fill(0, count($meaning_ids), '?'));

                $form_sql = implode(' OR ', array_fill(0, count($forms), 'w.word LIKE ?'));

                $db->statement('CREATE TEMPORARY TABLE tmp_mt_candidates (
                    text_id INT UNSIGNED NOT NULL,
                    w_id INT UNSIGNED NOT NULL,
                    s_id INT UNSIGNED NOT NULL,
                    word_id INT UNSIGNED NOT NULL,
                    PRIMARY KEY (text_id, w_id)) ENGINE=InnoDB');

                $db->insert(
                    'INSERT INTO tmp_mt_candidates
                    (text_id, w_id, s_id, word_id)
                 SELECT w.text_id, w.w_id, w.s_id, w.id
                 FROM words w
                 INNER JOIN texts t ON t.id = w.text_id
                 WHERE t.lang_id = ?
                   AND (' . $form_sql . ')',
                    array_merge([(int) $lemma->lang_id], $forms)
                );

                $db->statement('CREATE TEMPORARY TABLE tmp_mt_removed_positive (
                    text_id INT UNSIGNED NOT NULL,
                    w_id INT UNSIGNED NOT NULL,
                    PRIMARY KEY (text_id, w_id)) ENGINE=InnoDB');

                $db->insert(
                    'INSERT INTO tmp_mt_removed_positive (text_id, w_id)
                 SELECT DISTINCT mt.text_id, mt.w_id
                 FROM meaning_text mt
                 LEFT JOIN tmp_mt_candidates c
                    ON c.text_id = mt.text_id
                   AND c.w_id = mt.w_id
                 WHERE mt.meaning_id IN (' . $meaning_placeholders . ')
                   AND mt.relevance > 1
                   AND c.text_id IS NULL',
                    $meaning_ids
                );

                $result['deleted'] = $db->delete(
                    'DELETE mt
                 FROM meaning_text mt
                 LEFT JOIN tmp_mt_candidates c
                    ON c.text_id = mt.text_id
                   AND c.w_id = mt.w_id
                 WHERE mt.meaning_id IN (' . $meaning_placeholders . ')
                   AND c.text_id IS NULL',
                    $meaning_ids
                );

                $db->statement('CREATE TEMPORARY TABLE tmp_mt_blocked (
                    text_id INT UNSIGNED NOT NULL,
                    w_id INT UNSIGNED NOT NULL,
                    PRIMARY KEY (text_id, w_id)) ENGINE=InnoDB');

                $db->insert('INSERT IGNORE INTO tmp_mt_blocked (text_id, w_id)
                 SELECT mt.text_id, mt.w_id
                 FROM tmp_mt_candidates c
                 INNER JOIN meaning_text mt
                    ON mt.text_id = c.text_id
                   AND mt.w_id = c.w_id
                 WHERE mt.relevance > 1');

                $db->insert(
                    'INSERT IGNORE INTO tmp_mt_blocked (text_id, w_id)
                 SELECT mt.text_id, mt.w_id
                 FROM tmp_mt_removed_positive r
                 INNER JOIN meaning_text mt
                    ON mt.text_id = r.text_id
                   AND mt.w_id = r.w_id
                 WHERE mt.relevance > 1'
                );

                $result['reset'] = $db->update('UPDATE meaning_text mt
                 INNER JOIN tmp_mt_removed_positive r
                    ON r.text_id = mt.text_id
                   AND r.w_id = mt.w_id
                 LEFT JOIN tmp_mt_blocked b
                    ON b.text_id = mt.text_id
                   AND b.w_id = mt.w_id
                 SET mt.relevance = 1
                 WHERE mt.relevance = 0
                   AND b.text_id IS NULL');

                $result['updated'] = $db->update('UPDATE meaning_text mt
                 INNER JOIN tmp_mt_candidates c
                    ON c.text_id = mt.text_id
                   AND c.w_id = mt.w_id
                 LEFT JOIN tmp_mt_blocked b
                    ON b.text_id = mt.text_id
                   AND b.w_id = mt.w_id
                 SET
                    mt.relevance = CASE
                        WHEN mt.relevance = 1
                             AND b.text_id IS NOT NULL THEN 0
                        ELSE mt.relevance
                    END,
                    mt.s_id = c.s_id,
                    mt.word_id = c.word_id
                 WHERE mt.meaning_id IN (' . $meaning_placeholders . ')
                   AND (
                        NOT (mt.s_id <=> c.s_id)
                        OR NOT (mt.word_id <=> c.word_id)
                        OR (
                            mt.relevance = 1
                            AND b.text_id IS NOT NULL
                        )
                   )', $meaning_ids);

                $db->insert(
                    'INSERT INTO meaning_text
                    (meaning_id, text_id, s_id, word_id, relevance, w_id)
                 SELECT m.id, c.text_id, c.s_id, c.word_id,
                    CASE
                        WHEN b.text_id IS NOT NULL THEN 0
                        ELSE 1
                    END,
                    c.w_id
                 FROM meanings m
                 CROSS JOIN tmp_mt_candidates c
                 LEFT JOIN meaning_text mt
                    ON mt.meaning_id = m.id
                   AND mt.text_id = c.text_id
                   AND mt.w_id = c.w_id
                 LEFT JOIN tmp_mt_blocked b
                    ON b.text_id = c.text_id
                   AND b.w_id = c.w_id
                 WHERE m.lemma_id = ?
                   AND mt.meaning_id IS NULL',
                    [$this->id]
                );

                $counts = $db->select('SELECT ROW_COUNT() AS inserted_count');

                $result['inserted'] = (int) $counts[0]->inserted_count;

                return $result;
            });
        } finally {
            foreach (array_reverse($temporary_tables) as $table) {
                $db->statement('DROP TEMPORARY TABLE IF EXISTS ' . $table);
            }
        }

        \Illuminate\Support\Facades\Log::info('[meaning_text reconcile] lemma_id=' . $this->id, $result);

        return $result;
    }

    public function remove()
    {
        foreach ($this->meanings()->get() as $meaning) {
            if ($meaning->hasCollocations()) {
                abort(409, trans('collocations.lemma_in_use'));
            }
        }
        $this->audios()->detach();
        $this->wordforms()->detach();
        $this->labels()->detach();
        $this->phraseLemmas()->detach();
        $this->phrases()->detach();
        DB::statement("DELETE from meaning_phrase WHERE lemma_id=" . $this->id);

        // связи с другими леммами - фонетическими вариантами
        DB::statement("DELETE from lemma_variants WHERE lemma1_id=" . $this->id . " or lemma2_id=" . $this->id);
        /*        foreach ($this->variants as $lemma) {
            $lemma->variants()->detach($this->id);
        }
        $this->variants()->detach();*/

        if ($this->reverseLemma) {
            $this->reverseLemma->delete();
        }
        if ($this->features) {
            $this->features->delete();
        }

        $meanings = $this->meanings;

        foreach ($meanings as $meaning) {
            $meaning->phrases()->detach();
            $meaning->remove();
        }

        $bases = $this->bases;

        foreach ($bases as $base) {
            $base->delete();
        }

        // произношения
        foreach ($this->phonetics as $phonetic) {
            $phonetic->dialects()->detach();
            $phonetic->places()->detach();
            $phonetic->delete();
        }

        //        $this-> dialects()->detach();
        //        $this-> places()->detach();
        DB::statement("DELETE FROM dialect_lemma WHERE lemma_id=" . $this->id);
        DB::statement("DELETE FROM lemma_place WHERE lemma_id=" . $this->id);
        $this->delete();
    }

    public static function storeLemma($data)
    {
        //        $data['lemma'] = mb_ereg_replace("\/", "|", $data['lemma']);
        list($data['lemma'], $wordforms, $stem, $affix, $gramset_wordforms, $stems)
            = Grammatic::parseLemmaField($data);
        //dd($gramset_wordforms);        
        $lemma = self::store($data['lemma'], $data['pos_id'], $data['lang_id']);
        $lemma->is_norm = isset($data['is_norm']) && $data['is_norm'] != 1 ? 0 : 1;
        $lemma->save();

        $lemma->storeAddition($wordforms, $stem, $affix, $gramset_wordforms, $data, $data['wordform_dialect_id'], $stems);
        return $lemma;
    }

    public static function store($lemma, $pos_id, $lang_id)
    {
        //dd($lemma);        
        if (!$pos_id) {
            $pos_id = NULL;
        }
        $lemma = Lemma::create(['lemma' => $lemma, 'lang_id' => $lang_id, 'pos_id' => $pos_id]);
        //        $lemma->lemma_for_search = Grammatic::toSearchForm($lemma->lemma);
        $lemma->lemma_for_search = Grammatic::changeLetters($lemma->lemma, $lemma->lang_id);
        $lemma->save();
        return $lemma;
    }

    public function modify()
    {
        //        $this->lemma_for_search = Grammatic::toSearchForm($this->lemma);
        $this->lemma_for_search = Grammatic::changeLetters($this->lemma, $this->lang_id);
        $this->updated_at = date('Y-m-d H:i:s');
        $this->save();
    }

    public function updateTextLinks($updateTextWordformLinks = true)
    {
        $this->updateMeaningTextLinks();

        if ($updateTextWordformLinks) {
            $this->updateTextWordformLinks();
        }
    }

    /**
     * Stores relations with array of wordform (with gramsets) and create Wordform if is not exists
     * 
     * @param array $wordforms array of wordforms with pairs "id of gramset - wordform",
     *                         f.e. [<gramset_id1> => [<dialect_id1> => <wordform1>, ...], ..] ]
     * @param array $dialects array of dialects with pairs gramset - dialect
     *                         f.e. [<gramset_id1> => [<dialect_id1>, ...], ..] ]
     *                        is neccessary for changing dialect of wordform
     * 
     * @return NULL
     */
    public function storeWordformGramsets($wordforms, $dialects)
    {
        if (!$wordforms || !is_array($wordforms)) {
            return;
        }
        foreach ($wordforms as $gramset_id => $wordform_dialect) {
            $gramset_id = (!(int)$gramset_id) ? NULL : (int)$gramset_id;
            foreach ($wordform_dialect as $old_dialect_id => $text_wordforms) {
                $old_dialect_id = (!(int)$old_dialect_id) ? NULL : (int)$old_dialect_id;
                $this->deleteWordforms($gramset_id, $old_dialect_id);

                if (isset($dialects[$gramset_id]) && $dialects[$gramset_id] == 'all') {
                    foreach (Dialect::getByLang($this->lang_id) as $dialect) {
                        $this->addWordforms($text_wordforms, $gramset_id, $dialect->id);
                    }
                } else {
                    $dialect_id = (isset($dialects[$gramset_id]) && (int)$dialects[$gramset_id])
                        ? (int)$dialects[$gramset_id] : NULL;
                    $this->addWordforms($text_wordforms, $gramset_id, $dialect_id);
                }
            }
        }
        //exit(0); 
    }

    /**
     * Stores relations with array of wordform (without gramsets изначально) and create Wordform if is not exists
     * 
     * @param array $wordforms array of wordforms with pairs "id of gramset - wordform"
     * @param Int $dialect_id 
     * 
     * @return NULL
     */
    public function storeWordformsEmpty($wordforms, $dialect_id = '')
    {
        //exit(0);        
        if (!$wordforms || !is_array($wordforms)) {
            return;
        }
        $this->deleteWordformsEmptyGramsets();

        foreach ($wordforms as $wordform_info) {
            $wordform_info['gramset'] = ((int)$wordform_info['gramset']) ? (int)$wordform_info['gramset'] : NULL;
            if (!(int)$wordform_info['dialect']) {
                $wordform_info['dialect'] = ((int)$dialect_id) ? (int)$dialect_id : NULL;
            }
            $this->addWordforms($wordform_info['wordform'], $wordform_info['gramset'], $wordform_info['dialect']);
        }
    }

    public function deleteWordforms($gramset_id, $dialect_id)
    {
        $this->wordforms()
            ->wherePivot('gramset_id', $gramset_id)
            ->wherePivot('dialect_id', $dialect_id)
            ->detach();
    }

    public function deleteWordformsEmptyGramsets()
    {
        $this->wordforms()
            ->wherePivot('gramset_id', NULL)
            ->detach();
    }

    public function updateWordformAffixes($for_all = false)
    {
        list($stem, $affix) = $this->getStemAffix();
        if (!$stem) {
            return false;
        }

        $wordforms = $this->wordforms()->where('wordform', 'NOT LIKE', '% %');
        if (!$for_all) {
            $wordforms = $wordforms->whereNull('affix');
        }
        $wordforms = $wordforms->whereNotNull('gramset_id')->get();
        //dd($wordforms);        
        foreach ($wordforms as $wordform) {
            $w_affix = $this->affixForWordform($wordform->wordform);
            //print "<p>".$lemma->lemma. " = ". $wordform->wordform. " = $w_affix</p>";  
            $wordform->updateAffix($this->id, $wordform->pivot->gramset_id, $w_affix);
        }
        return true;
    }

    public function generateWordforms($dialect_id, $update_bases = false, $without_remove = false)
    {
        $name_num = $this->getNameNum();
        $is_reflexive = ($this->features && $this->features->reflexive) ? 1 : null;

        $stems = $this->getBases($dialect_id);
        //dd($stems);        
        //dd($name_num);     
        if ($update_bases) {
            $this->updateBases($stems, $dialect_id);
        }

        if (!$without_remove) {
            $this->wordforms()->wherePivot('dialect_id', $dialect_id)->detach();
        }

        return Grammatic::wordformsByStems($this->lang_id, $this->pos_id, $dialect_id, $name_num, $stems, $is_reflexive);
    }

    public function generateWordform($gramset_id, $dialect_id, $update_bases = false)
    {
        $name_num = $this->getNameNum();
        $is_reflexive = ($this->features && $this->features->reflexive) ? 1 : null;
        $stems = $this->getBases($dialect_id);
        //dd($stems);        
        //dd($name_num);     
        if ($update_bases) {
            $this->updateBases($stems, $dialect_id);
        }

        return Grammatic::wordformByStems($this->lang_id, $this->pos_id, $dialect_id, $gramset_id, $stems, $name_num, $is_reflexive);
    }

    public function reloadWordforms($dialect_id, $with_updateText = false, $without_remove = false)
    {
        $gramset_wordforms = $this->generateWordforms($dialect_id, true, $without_remove);
        //dd($dialect_id, $gramset_wordforms);        
        if ($gramset_wordforms) {
            $this->storeWordformsFromSet($gramset_wordforms, $dialect_id);
            if ($with_updateText) {
                $this->updateTextWordformLinks(); //updateTextLinks();
            }
        }
    }

    /**
     * 
     * @param array $phonetic_dialects [<phonetic1>=>[<dialect1_id>=>[<place1_id>, ...], ...], ...]
     */
    public function updatePhoneticDialects($phonetic_dialects)
    {
        if (sizeof($phonetic_dialects) == 1 && $this->lemma == Arrays::array_key_first($phonetic_dialects) && !$this->phonetics()->count()) {
            return;
        }
        foreach ($phonetic_dialects as $phonetic => $dialects) {
            $phonetic_obj = $this->phonetics()->where('phonetic', $phonetic)->first();
            if (!$phonetic_obj) {
                $phonetic_obj = Phonetic::firstOrCreate(['lemma_id' => $this->id, 'phonetic' => $phonetic]);
            }
            $phonetic_obj->updateDialects($dialects);
        }
    }

    public function updateWordformTotal()
    {
        $db = DB::connection($this->getConnectionName());

        $total = $db->table('lemma_wordform')
            ->where('lemma_id', $this->id)
            ->count();

        $db->table('lemmas')
            ->where('id', $this->id)
            ->where(function ($query) use ($total) {
                $query->whereNull('wordform_total')
                    ->orWhere('wordform_total', '<>', $total);
            })
            ->update(['wordform_total' => $total]);

        $this->wordform_total = $total;
        $this->syncOriginalAttribute('wordform_total');

        return $total;
    }

    public function createInitialWordforms()
    {
        $stems = $this->updateBases();
        //dd($stems);            
        $dialects = $this->dialectIds();
        //dd($lemma, $dialects);                
        $gramset_wordforms = Grammatic::wordformsByStems(
            $this->lang_id,
            $this->pos_id,
            $dialects[0] ?? null,
            Grammatic::nameNumFromNumberField($this->features->number ?? null),
            $stems,
            $this->features->reflexive ?? null
        );
        //dd($gramset_wordforms);         
        if ($gramset_wordforms) {
            $this->storeWordformsFromSet($gramset_wordforms, $dialects[0] ?? null);
            $this->updateTextWordformLinks();
            $this->updated_at = date('Y-m-d H:i:s');
            $this->save();
        }
    }

    public function reloadStemAffixByWordforms()
    {
        list($max_stem, $affix) = $this->getStemAffixByWordforms();
        if (!$this->reverseLemma) {
            $this->createReverseLemma($max_stem, $affix);
        }

        $lemma_stem = preg_replace("/\|\|/", '', $this->reverseLemma->stem);

        if ($max_stem != $lemma_stem || $affix != $this->reverseLemma->affix) {
            $this->reverseLemma->stem = $max_stem;
            $this->reverseLemma->affix = $affix;
            $this->reverseLemma->save();
        }
    }

    public function textWordformPairKeys()
    {
        $rows = DB::table('lemma_wordform')
            ->where('lemma_id', $this->id)
            ->whereNotNull('gramset_id')
            ->select('wordform_id', 'gramset_id')
            ->distinct()
            ->get();

        $pairs = [];

        foreach ($rows as $row) {
            $key = $row->wordform_id . ':' . $row->gramset_id;
            $pairs[$key] = [
                (int) $row->wordform_id,
                (int) $row->gramset_id,
            ];
        }

        return $pairs;
    }
}
