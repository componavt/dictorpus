<?php

namespace App\Models\Dict;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
//use Arrays;

use App\Library\Grammatic;
use App\Library\Grammatic\KarGram;
use App\Library\Str;

use App\Models\User;
use App\Models\Corpus\Text;
use App\Models\Corpus\Word;

use App\Models\Dict\Audio;
//use App\Models\Dict\Label;
use App\Models\Dict\PartOfSpeech;
use App\Traits\Scopes\ForLangAndPos;

/**
 * @property int|null $lang_id
 * @property string|null $lemma
 * @property string|null $lemma_for_search
 * @property int|null $pos_id
 * @property int $is_norm
 */
class Lemma extends Model
{
    protected $fillable = ['lemma', 'lang_id', 'pos_id', 'lemma_for_search', 'wordform_total', 'is_norm'];

    use \App\Traits\Modify\LemmaModify;
    use \App\Traits\Search\LemmaSearch;
    use \App\Traits\Select\LemmaSelect;
    use \Venturecraft\Revisionable\RevisionableTrait;

    protected $revisionEnabled = true;
    protected $dontKeepRevisionOf = ['wordform_total'];
    protected $revisionCleanup = true; //Remove old revisions (works only when used with $historyLimit)
    protected $historyLimit = 500; //Stop tracking revisions after 500 changes have been made.
    protected $revisionCreationsEnabled = true; // By default the creation of a new model is not stored as a revision. Only subsequent changes to a model is stored.
    protected $revisionFormattedFields = array(
        //        'title'  => 'string:<strong>%s</strong>',
        //        'public' => 'boolean:No|Yes',
        //        'modified_at' => 'datetime:d/m/Y g:i A',
        //        'deleted_at' => 'isEmpty:Active|Deleted'
        'updated_at' => 'datetime:m/d/Y g:i A'
    );
    protected $revisionFormattedFieldNames = array(
        //        'title' => 'Title',
        //        'small_name' => 'Nickname',
        //        'deleted_at' => 'Deleted At'
    );

    /**
     * Атрибуты, которые должны быть преобразованы к датам.
     *
     * @var array
     */
    protected $dates = [
        'created_at',
        'updated_at',
    ];
    public static function boot()
    {
        parent::boot();
    }

    //Scopes
    use \App\Traits\Scopes\ForLangAndPos;
    use \App\Traits\Scopes\LemmasForLdl;
    use \App\Traits\Scopes\LemmasForConcept;
    use \App\Traits\Scopes\LemmasInTexts;

    // Belongs To Methods
    use \App\Traits\Methods\toSqlFull;
    use \App\Traits\Methods\search\lemmasByDialects;

    // Belongs To Relations
    use \App\Traits\Relations\BelongsTo\Lang;
    use \App\Traits\Relations\BelongsTo\ReverseLemma;
    use \App\Traits\Relations\BelongsTo\POS;

    // Belongs To Many Relations
    //    use \App\Traits\Relations\BelongsToMany\Dialects;
    use \App\Traits\Relations\BelongsToMany\Informants;
    use \App\Traits\Relations\BelongsToMany\Labels;
    use \App\Traits\Relations\BelongsToMany\LemmaVariants;
    //    use \App\Traits\Relations\BelongsToMany\Places;
    use \App\Traits\Relations\BelongsToMany\WordformDialects;
    use \App\Traits\Relations\BelongsToMany\Wordforms;

    // Has Many Relations
    use \App\Traits\Relations\HasMany\Meanings;
    use \App\Traits\Relations\HasMany\Bases;
    use \App\Traits\Relations\HasMany\Phonetics;
    
    // Scopes
//    use \App\Models\Scopes\ID;
//    use \App\Models\Scopes\LangID;
//    use \App\Models\Scopes\Wordform;

    /**
     * Gets gramsets, that has any wordforms of this lemma
     * 
     * @return Builder
     */
    public function gramsets()
    {
        return $this->belongsToMany(Gramset::class, 'lemma_wordform')
            ->orderBy('sequence_number');
    }

    // Lemma __has one__ LemmaFeature
    public function features()
    {
        return $this->hasOne(LemmaFeature::class, 'id', 'id');
    }

    public function phraseLemmas()
    {
        $builder = $this->belongsToMany(Lemma::class, 'lemma_phrase', 'phrase_id');
        return $builder;
    }

    public function phrases()
    {
        $builder = $this->belongsToMany(Lemma::class, 'lemma_phrase', 'lemma_id', 'phrase_id');
        return $builder;
    }

    public function audios()
    {
        return $this->belongsToMany(Audio::class);
    }

    public function getWordformDialectIdAttribute()
    {
        foreach ($this->meanings as $meaning) {
            $dialect = $meaning->dialects()->first();
            if ($dialect) {
                return $dialect->id;
            }
        }
        return $this->lang->mainDialect();
    }

    public function featuresToArray()
    {
        $out = [];
        if ($this->features) {
            foreach ($this->features->allowFeatures() as $f) {
                $out[$f] = $this->features->{$f};
            }
        }
        return $out;
    }

    public function isChangable()
    {
        if (in_array($this->pos_id, PartOfSpeech::notChangeablePOSIdList())) { // неизменяемая часть речи
            return false;
        }
        if ($this->features && !empty($this->features->without_gram)) {  // неизменяемое как признак
            return false;
        }
        return true;
    }

    public function conceptNames()
    {
        $locale = LaravelLocalization::getCurrentLocale();
        $concepts = [];
        foreach ($this->meanings as $meaning) {
            //dd($meaning->concepts()->pluck('text_'.$locale)->toArray());            
            $concepts = array_merge($concepts, $meaning->concepts()->pluck('text_' . $locale)->toArray());
        }
        return join('; ', $concepts);
    }

    public function dialectIds()
    {
        $ids = [];
        $lemma_id = $this->id;
        $dialects_from_meanings = Dialect::whereIn('id', function ($q1) use ($lemma_id) {
            $q1->select('dialect_id')->from('dialect_meaning')
                ->whereIn('meaning_id', function ($query) use ($lemma_id) {
                    $query->select('id')->from('meanings')
                        ->whereLemmaId($lemma_id);
                });
        });
        if ($dialects_from_meanings->count()) {
            return $dialects_from_meanings->pluck('id')->toArray();
        }
        $dialects_from_wordforms = Dialect::whereIn('id', function ($q1) use ($lemma_id) {
            $q1->select('dialect_id')->from('lemma_wordform')
                ->whereLemmaId($lemma_id);
        });
        return $dialects_from_wordforms->pluck('id')->toArray();
    }

    public function labelStatus($label_id)
    {
        return $this->labels()->wherePivot('label_id', $label_id)->first()->pivot->status;
    }

    public function meaningsWithBestExamples()
    {
        return $this->meanings()->whereIn('id', function ($q) {
            $q->select('meaning_id')->from('meaning_text')
                ->whereRelevance(10);
        })->get();
    }

    public static function getLemmaById($id)
    {
        $obj = self::find($id);
        if (!$obj) {
            return FALSE;
        }
        return $obj->lemma;
    }

    public static function getPOSidById($id)
    {
        $obj = self::find($id);
        if (!$obj) {
            return FALSE;
        }
        return $obj->pos_id;
    }

    /**
     * @return Array of bases
     */
    public function getBases($dialect_id = null)
    {
        $bases = [];
        for ($i = 0; $i < 9; $i++) {
            $bases[$i] = $this->getBase($i, $dialect_id, $bases);
        }
        if ($this->lang_id != 1 && $this->reverseLemma) {
            $bases[10] = $this->harmony();
        }
        if (!$bases[2]) {
            $bases[2] = $this->getBase(2, $dialect_id, $bases);
        }
        // for olo base 4 is formed after base5
        if (!$bases[4]) {
            $bases[4] = $this->getBase(4, $dialect_id, $bases);
        }
        //dd($bases);        
        return $bases;
    }

    public function harmony()
    {
        if ($this->lang_id == 1) {
            return null;
        }
        return KarGram::isBackVowels($this->reverseLemma->stem . $this->reverseLemma->affix);
    }

    /**
     * @return String
     */
    public function getBase($base_n, $dialect_id = null, $bases = null)
    {
        $base = $this->getBaseFromDB($base_n, $dialect_id);
        //dd($base);
        if ($base) {
            return $base;
        }
        //dd($base_n, $dialect_id);        
        if ($dialect_id) {
            $base = Grammatic::getStemFromStems($bases, $base_n, $this->lang_id,  $this->pos_id, $dialect_id, $this->lemma);
            //dd($base_n, $base);
            if (!$base) {
                $is_reflexive = $this->features && $this->features->reflexive ? true : false;
                $base = Grammatic::getStemFromWordform($this, $base_n, $this->lang_id,  $this->pos_id, $dialect_id, $is_reflexive);
                //dd($base_n,$base);                
            }
        }
        if (!$base) {
            $base = $this->getBaseFromDB($base_n);
        }

        return $base;
    }

    public function getBaseFromDB(int $base_n, $dialect_id = null)
    {
        $base_obj = $this->bases()->where('base_n', $base_n);
        if ($dialect_id) {
            $base_obj = $base_obj->where('dialect_id', $dialect_id);
        }
        $base_obj = $base_obj->first();

        if ($base_obj) {
            return $base_obj->base;
        }
        return null;
    }

    public function getAudioUrls()
    {
        return Audio::getUrlsByLemmaId($this->id);
    }

    /**
     * Выбирает диалект для автозаполнения словоформ.
     *
     * Приоритет — первый по порядку списка диалект,
     * для которого у леммы есть словоформы.
     * Если таких диалектов нет — первый диалект языка.
     *
     * @return int|null
     */
    public function wordformDialectPrefer()
    {
        $dialect_ids = array_keys(
            Dialect::getList($this->lang_id)
        );

        if (!$dialect_ids) {
            return null;
        }

        $rows = DB::table('lemma_wordform as lw')
            ->join('wordforms as w', 'w.id', '=', 'lw.wordform_id')
            ->where('lw.lemma_id', $this->id)
            ->whereIn('lw.dialect_id', $dialect_ids)
            ->select('lw.dialect_id')
            ->distinct()
            ->get();

        $available_dialects = [];

        foreach ($rows as $row) {
            $available_dialects[(int) $row->dialect_id] = true;
        }

        foreach ($dialect_ids as $dialect_id) {
            if (isset($available_dialects[(int) $dialect_id])) {
                return (int) $dialect_id;
            }
        }

        return (int) $dialect_ids[0];
    }

    public function countWordformsByDialect(int $dialect_id)
    {
        return $this->wordforms()
            ->wherePivot('dialect_id', $dialect_id)
            ->count();
    }

    public function wordformsByDialect($dialect_id)
    {
        return $this->wordforms()->orderBy('wordform')
            ->wherePivot('dialect_id', $dialect_id)
            ->get();
    }

    public function wordformsByGramsetDialect($gramset_id, $dialect_id)
    {
        return $this->wordforms()->orderBy('wordform')
            ->wherePivot('gramset_id', $gramset_id)
            ->wherePivot('dialect_id', $dialect_id)
            ->get();
    }

    public function inflectionForms($dialect_id, $for_site = false)
    {
        $total_gramsets = 0;
        if (!$this->pos) {
            return '';
        }

        if ($this->pos->isName()) {
            $total_gramsets = $this->features && $this->features->number > 0 ? 14 : 28; //Gramset::countForPosLang(PartOfSpeech::getIDByCode('NOUN'), $lang_id);
            $gramsets = $this->features && $this->features->number == 1 ? [24, 22] : [3, 4]; // gen. sg, part. sg 
            // TODO: что насчет plural tantum ?
        } elseif ($this->pos->isVerb()) {
            if ($this->features && $this->features->impersonal) {
                $total_gramsets = 15;
                $gramsets = [28]; // ind. pres. 1sg, ind. pres. 3sg 
            } else {
                $total_gramsets = 125;
                $gramsets = [26, 28]; // ind. pres. 1sg, ind. pres. 3sg 
            }
            // TODO: безличные  	ajottua            
        }

        if (
            empty($gramsets) || empty($total_gramsets)
            || $this->wordforms()->wherePivot('dialect_id', $dialect_id)->count() < $total_gramsets
        ) {
            return '';
        }

        $wordforms = [];
        $max_stem = preg_replace("/\|\|/", '', $this->reverseLemma->stem);
        foreach ($gramsets as $gramset_id) {
            $wforms = $this->wordformsByGramsetDialect($gramset_id, $dialect_id);
            if (!$wforms || !isset($wforms[0])) {
                return '';
            }
            $tmp = [];
            foreach ($wforms as $w) {
                if (!preg_match("/^" . $max_stem . "(.*)$/u", $w->wordform, $regs)) {
                    return '';
                }
                $tmp[] = isset($regs[1]) ? '-' . $regs[1] : '';
            }
            $wordforms[$gramset_id] = join('/', $tmp);
        }
        return ' (' . join(',' . ($for_site ? '&nbsp;' : ' '), $wordforms) . ')';
    }

    public function zaikovTemplate()
    {
        $lang_id = 4;
        $dialect_id = 46;
        if ($this->lang_id != $lang_id) {
            return $this->lemma;
        }
        return $this->dictionaryTemplate($dialect_id, true);
    }

    /**
     * возвращает строку типа aasin||ajaj|a (-an, -ua)
     *
     * @param int $dialect_id
     * @param boolean $for_site : если true, то заменить пробел на &nbsp;
     * @return string
     */
    public function dictionaryTemplate($dialect_id, $for_site = false)
    {
        $template = $this->stemAffixForm(); // aasin||ajaj|a
        return $template . $this->inflectionForms($dialect_id, $for_site);
    }

    /**
     *  Gets wordforms for given gramset, dialects and search string (wordform or pattern, e.g. '%čin')
     * 
     * @param int $gramset_id
     * @param int $dialect_id
     * 
     * @return String or NULL
     */
    public function wordformsForSearch($gramsets, $dialects, $wordforms)
    {
        if (!$wordforms[1] && !$gramsets[1]) {
            return null;
        }
        $out = [];

        foreach ($wordforms as $i => $wordform_str) {
            if (!$wordform_str && !$gramsets[$i]) {
                continue;
            }
            $wordform_for_search = Grammatic::toSearchByPattern($wordform_str, $this->lang_id);

            $wordform_coll = $this->wordforms()->orderBy('wordform');
            if ($wordform_for_search) {
                $wordform_coll->where('lemma_wordform.wordform_for_search', 'rlike', $wordform_for_search);
            }
            if ($gramsets[$i]) {
                $wordform_coll->where('gramset_id', $gramsets[$i]);
            }
            if (isset($dialects[0]) && $dialects[0]) {
                $wordform_coll->whereIn('dialect_id', $dialects);
            }
            //            $query = str_replace(array('?'), array('\'%s\''), $wordform_coll->toSql());
            //            $query = vsprintf($query, $wordform_coll->getBindings());     
            //dd($query);            
            $wordform_coll = $wordform_coll->get();
            foreach ($wordform_coll as $wordform) {
                $out[] = $wordform->wordform;
            }
        }
        return join(', ', array_unique($out));
    }

    /**
     *  Gets wordforms for given gramset and dialect
     * 
     * @param int $gramset_id
     * @param int $dialect_id
     * 
     * @return String or NULL
     */
    public function wordform($gramset_id, $dialect_id, $with_search_link = NULL)
    {
        if (!$gramset_id) {
            $gramset_id = NULL;
        }
        if (!$dialect_id) {
            $dialect_id = NULL;
        }
        $wordform_coll = $this->wordformsByGramsetDialect($gramset_id, $dialect_id);

        if (!$wordform_coll) {
            return NULL;
        } else {
            $wordform_arr = [];
            foreach ($wordform_coll as $wordform) {
                $w = $wordform->wordform;
                if ($with_search_link) {
                    $w = $this->wordformWithLink($w, $wordform);
                }
                $wordform_arr[] = $w;
            }
            sort($wordform_arr);
            return join(', ', $wordform_arr);
        }
    }

    public function wordformWithLink($w, $wordform)
    {
        $lang_id = $this->lang_id;
        $gramset_id = $wordform->pivot->gramset_id;

        $sql = 'SELECT COUNT(*) AS word_count
            FROM text_wordform AS tw
                FORCE INDEX (idx_tw_form_gram_rel_word)
            STRAIGHT_JOIN texts AS t ON t.id = tw.text_id
            WHERE tw.wordform_id = ?
              AND tw.relevance > 0
              AND t.lang_id = ?';

        $bindings = [
            $wordform->id,
            $lang_id,
        ];

        if ($gramset_id === null) {
            $sql .= ' AND tw.gramset_id IS NULL';
        } else {
            $sql .= ' AND tw.gramset_id = ?';
            $bindings[] = $gramset_id;
        }

        $rows = DB::connection('mysql')->select($sql, $bindings);
        $word_count = (int) $rows[0]->word_count;

        if (!$word_count) {
            return $w;
        }

        return '<a href="' . LaravelLocalization::localizeURL(
            '/corpus/text/?search_lang=' . $lang_id
                . '&search_word='
                . Grammatic::changeLetters($wordform->wordform, $lang_id)
        ) . '" title="' . $word_count . '">' . $w . '</a>';
    }

    public function getWordformsByWord($word)
    {
        //dd($word);        
        //        return $this->wordforms()->where('wordform','like',$word)->orderByRaw('wordform collate utf8_unicode_ci')->get();
        return $this->wordforms()->whereRaw("wordform like '" . addslashes($word) . "' collate utf8_unicode_ci")->get();
    }

    public function getGramsetsByWord($word)
    {
        $wordforms = $this->getWordformsByWord($word);
        //dd($wordforms);        
        $gramsets = [];
        foreach ($wordforms as $wordform) {
            if ($wordform->pivot->gramset_id) {
                $gramsets[] = $wordform->pivot->gramset_id;
            }
        }
        return array_unique($gramsets);
    }

    public function getStemAffix()
    {
        if (!$this->reverseLemma) {
            $this->createReverseLemma();
        }
        if (!$this->reverseLemma) {
            dd('It is not possible to create reverse lemma for ' . $this->id);
        }
        return [$this->reverseLemma->stem, $this->reverseLemma->affix];
    }

    public function getWordformsCONLL($word)
    {
        $gramsets = $this->getGramsetsByWord($word);
        $features = [];
        foreach ($gramsets as $gramset_id) {
            $gramset = Gramset::find($gramset_id);
            if (!$gramset) {
                continue;
            }
            $gramset_feats = $gramset->toCONLL();
            if ($gramset_feats) {
                $features[] = $gramset_feats;
            }
        }
        return $features;
    }

    public function featsToCONLL($word)
    {
        $lemma_feats = [];
        if ($this->features) {
            $lemma_feats = $this->features->toCONLL();
        }
        //dd($lemma_feats); 
        $wordform_feats = $this->getWordformsCONLL($word);
        if (!sizeof($wordform_feats)) {
            if (!sizeof($lemma_feats)) {
                return "_";
            } else {
                return join('|', $lemma_feats);
            }
        }
        //dd($wordform_feats);
        $features = [];
        foreach ($wordform_feats as $feats) {
            $f = array_unique(array_merge($lemma_feats, $feats));
            if (sizeof($f)) {
                $features[] = join('|', $f);
            }
        }
        return join('#', $features);
    }

    public function featsToString()
    {
        $features = [];
        if ($this->features) {
            foreach (array_values($this->features->filledFeatures()) as $field) {
                if (is_array($field)) {
                    $values = trans('dict.' . $field['title'] . 's');
                    if (isset($values[$field['value']])) {
                        $value = $values[$field['value']];
                        if ($field['title'] == 'degree') {
                            $value .= ' ' . trans('dict.' . $field['title']);
                        }
                        $features[] = $value;
                    }
                } else {
                    $features[] = trans('dict.' . $field);
                }
            }
        }
        if (!sizeof($features)) {
            return null;
        }
        return '(' . join(', ', $features) . ')';
    }

    public function phraseListWithLink()
    {
        if (!$this->phrases()) {
            return NULL;
        }
        //dd($this->phrases);        
        $list = [];
        foreach ($this->phrases as $lemma) {
            $list[] = '<a href="' . LaravelLocalization::localizeURL('/dict/lemma/' . $lemma->id) . '">' . $lemma->lemma . '</a>';
        }
        return join('; ', $list);
    }

    public function phraseLemmasListWithLink()
    {
        if ($this->pos_id != PartOfSpeech::getPhraseID() || !$this->phraseLemmas()) {
            return NULL;
        }
        //dd($this);        
        $list = [];
        foreach ($this->phraseLemmas as $lemma) {
            $list[] = '<a href="' . LaravelLocalization::localizeURL('/dict/lemma/' . $lemma->id) . '">' . $lemma->lemma . '</a>';
        }
        return join('; ', $list);
    }

    public function phraseMeaning()
    {
        $interpretation = [];
        foreach ($this->meanings as $meaning_obj) {
            $interpretation[] = $meaning_obj->getMultilangMeaningTextsStringLocale();
        }

        if (!sizeof($interpretation)) {
            return NULL;
        }
        return join('; ', $interpretation);
    }

    public function variantsWithLink()
    {
        $list = [];
        foreach ($this->variants as $lemma) {
            $dialects = [];
            foreach ($lemma->wordformDialects->unique() as $dialect) {
                $dialects[] = $dialect->name;
            }
            foreach ($lemma->meanings as $meaning) {
                foreach ($meaning->dialects as $dialect) {
                    if (!in_array($dialect->name, $dialects)) {
                        $dialects[] = $dialect->name;
                    }
                }
            }
            $l = '<a href="' . LaravelLocalization::localizeURL('/dict/lemma/' . $lemma->id) . '">' . $lemma->lemma . '</a>';
            if (sizeof($dialects)) {
                $l .= ' (' . join(', ', $dialects) . ')';
            }
            $list[] =  $l;
        }
        return join('; ', $list);
    }

    public function omonymsListWithLink()
    {
        $lemmas = self::where('lemma', $this->lemma)
            ->where('lang_id', $this->lang_id)
            ->where('id', '<>', $this->id)->get();
        if (!sizeof($lemmas)) {
            return NULL;
        }
        $list = [];
        foreach ($lemmas as $lemma) {
            $list[] = '<a href="' . LaravelLocalization::localizeURL('/dict/lemma/' . $lemma->id) . '">' . $lemma->lemma . '</a> (' . ($lemma->pos ? $lemma->pos->name : '') . ')';
        }
        return join('; ', $list);
    }

    public function reverse()
    {
        $str = $this->lemma;
        return Str::reverse($str);
        /*        $reverse = '';
        for ($i = mb_strlen($str); $i>=0; $i--) {
            $reverse .= mb_substr($str, $i, 1);
        }
        return $reverse;*/
    }

    /**
     * Gets array of unique dialects, that has any wordforms of this lemma
     * 
     * @param $lemma_id
     * @return Array [NULL=>'', 2=>'средневепсский говор',...]
     */
    public function existDialects()
    {
        $dialect_ids = DB::table('lemma_wordform')
            ->leftJoin('dialects', 'dialects.id', '=', 'lemma_wordform.dialect_id')
            ->where('lemma_id', $this->id)
            ->orderBy('sequence_number')
            ->groupBy('dialect_id')->get(['dialect_id']);
        $dialects = [];

        foreach ($dialect_ids as $dialect) {
            if (!$dialect->dialect_id) {
                $dialects[$dialect->dialect_id] = '';
            } else {
                $dialects[$dialect->dialect_id] = Dialect::find($dialect->dialect_id)->name;
            }
        }
        //       asort($dialects);
        return $dialects;
    }

    /**
     * Gets array of unique grammatical sets, that has any wordforms of this lemma
     * 
     * @return array [NULL=>'', 
     *                  26=>'индикатив, презенс, 1 л., ед. ч., положительная форма',...]
     */
    public function existGramsets()
    {
        $gramsets = [];
        if ($this->wordforms()->wherePivot('gramset_id', NULL)->count()) {
            $gramsets[NULL] = '';
        }
        $gramset_coll = $this->gramsets()
            ->groupBy('id')
            ->get();
        foreach ($gramset_coll as $gramset) {
            $gramsets[$gramset->id] = $gramset->gramsetString();
        }
        return $gramsets;
    }

    /**
     * Gets array of unique grammatical sets, that has any wordforms of this lemma
     * 
     * @return array [NULL=>'', 
     *                  26=>'индикатив, презенс, 1 л., ед. ч., положительная форма',...]
     */
    public function existGramsetsGrouped()
    {
        $gramsets = [];
        if ($this->wordforms()->wherePivot('gramset_id', NULL)->count()) {
            $gramsets[NULL][NULL] = '';
        }
        $gramset_coll = $this->gramsets()
            //                           ->groupBy('id')
            ->get();

        foreach (Gramset::getGroupedList($this->pos_id, $this->lang_id) as $category_name => $category_gramsets) {
            foreach ($category_gramsets as $gramset_id => $gramset_name) {
                if ($gramset_coll->contains($gramset_id)) {
                    $gramsets[$category_name][$gramset_id] = $gramset_name;
                }
            }
        }
        return $gramsets;
    }

    /**
     * Gets a collection of wordforms with gramsets and sorted by sequence_number of gramsets
     * @return Collection of Wordform Objects
     * 
     */
    public function wordformsWithGramsets($dialect_id = NULL)
    {
        //        $dialects = Dialect::existDialects();
        $wordforms = $this->wordforms()->get();
        dd($wordforms);
        foreach ($wordforms as $wordform) {
            $gramset = $wordform->lemmaDialectGramset($this->id, $dialect_id)->first(); // А МОЖЕТ МАССИВ?

            if ($gramset) {
                $wordform->gramset = $gramset;
                //                $wordform->gramset_id = $gramset->id;
                //                $wordform->gramsetString = $gramset->gramsetString();
                $wordform->sequence_number = $gramset->sequence_number;
            }
        }
        $wordforms = $wordforms->sortBy('sequence_number');
        //print "<pre>";        
        //dd($wordforms);
        //print "</pre>";        
        return $wordforms;
    }

    /**
     * Gets a collection of wordforms without gramsets and sorted by id
     * @return Wordform Object
     */
    public function wordformsWithoutGramsets()
    {
        $wordforms = $this->wordforms()->wherePivot('gramset_id', NULL)->get();
        return $wordforms;
    }

    /**
     * Gets a collection of wordforms for ALL gramsets and sorted by sequence_number of gramsets
     * 
     * @param $dialect_id
     * @return Collection of Wordform Objects
     */
    public function wordformsWithAllGramsets($dialect_id = NULL)
    {
        $gramsets = Gramset::getGroupedList($this->pos_id, $this->lang_id);
        if ($dialect_id) {
            $dialects = [$dialect_id => Dialect::getNameByID($dialect_id)];
        } else {
            $dialects = [NULL => ''] + Dialect::getList($this->lang_id);
        }

        $wordforms = NULL;
        //dd($gramsets);            
        foreach ($gramsets as $category_name => $category_gramsets) {
            foreach (array_keys($category_gramsets) as $gramset_id) {
                //                         ->withPivot('dialect_id',NULL)
                foreach (array_keys($dialects) as $dialect_id) {
                    if (!(int)$dialect_id) {
                        $dialect_id = NULL;
                    }
                    //dd($dialect_id);        
                    $wordform = $this->wordforms()
                        ->wherePivot('gramset_id', $gramset_id)
                        ->wherePivot('dialect_id', $dialect_id)
                        //->first();
                        ->get();
                    $wordforms[$category_name][$gramset_id][$dialect_id] = $wordform;
                }
            }
        }
        //dd($wordforms);        
        return $wordforms;
    }

    // Lemma has any Gramsets
    public function hasGramsets($wordform_id = '', $dialect_id = '')
    {
        $builder = $this->belongsToMany(Gramset::class, 'lemma_wordform');
        if ($wordform_id !== '') {
            $builder = $builder->wherePivot('wordform_id', $wordform_id);
        }
        if ($dialect_id !== '') {
            $builder = $builder->wherePivot('dialect_id', $dialect_id);
        }
        return $builder;
    }

    public function maxMeaningN()
    {
        //        $last_meaning = $this->meanings()->orderBy('meaning_n', 'desc')->first();
        $last_meaning = $this->meanings()->selectRaw('max(meaning_n) as meaning_n')->first();
        if (!$last_meaning) {
            return 0;
        }
        return $last_meaning->meaning_n;
    }
    /**
     * Gets meaning_n for next meaning created
     * 
     * @return int
     */
    public function getNewMeaningN()
    {
        return 1 + $this->maxMeaningN();
    }

    public function uniqueWordforms()
    {
        $wordforms = [];
        foreach ($this->wordforms as $wordform) {
            $wordforms[] = $wordform->getMainPart();
        }
        return array_unique($wordforms);
    }

    public function extractStem()
    {
        $affix = '';
        $stem = $this->lemma;
        /*if ($this->id == 42093) {
   dd($stem, $affix);
} */
        //print "\n".join("\n ",$this->uniqueWordforms())."\n";

        foreach ($this->uniqueWordforms() as $wordform) {
            while (!preg_match("/^" . $stem . "/", $wordform)) {
                $affix = mb_substr($stem, -1, 1) . $affix;
                $stem = mb_substr($stem, 0, mb_strlen($stem) - 1);
                //print "\n$wordform, $stem";                
            }
        }
        return [$stem, $affix];
    }

    /**
     * @return Boolean is true, if this lemma can have wordforms, 
     * i.e the part of speech in this language has grammatical sets
     */
    public function isChangeable()
    {
        $lang = $this->lang_id;
        $pos = $this->pos_id;
        return (bool)DB::table('gramset_pos')->where('lang_id', $lang)
            ->where('pos_id', $pos)->count();
    }

    public static function countByLang($lang_id)
    {
        return self::where('lang_id', $lang_id)->count();
    }

    /**
     * Gets count of sentence-examples
     * 
     * @return int
     */
    public function countExamples()
    {
        $lemma_id = $this->id;
        $texts = DB::table('meaning_text')
            ->whereIn('meaning_id', function ($q) use ($lemma_id) {
                $q->select('id')->from('meanings')
                    ->where('lemma_id', $lemma_id);
            })->groupBy('text_id', 'w_id')->get();
        //dd($texts->toSql());                     
        return sizeof($texts);
    }

    /**
     * Gets count of the checked sentence-examples
     * (relevance >1)
     * 
     * @return int
     */
    public function countCheckedExamples()
    {
        $lemma_id = $this->id;
        $texts = DB::table('meaning_text')
            ->where('relevance', '>', 1)
            ->whereIn('meaning_id', function ($q) use ($lemma_id) {
                $q->select('id')->from('meanings')
                    ->where('lemma_id', $lemma_id);
            })->groupBy('text_id', 'w_id')->get();
        //dd($texts->toSql());                     
        return sizeof($texts);
    }

    /**
     * Gets count of the checked sentence-examples
     * (relevance >1)
     * 
     * @return int
     */
    public function countUncheckedExamples()
    {
        $lemma_id = $this->id;
        $texts = DB::table('meaning_text')
            ->where('relevance', 1)
            ->whereIn('meaning_id', function ($q) use ($lemma_id) {
                $q->select('id')->from('meanings')
                    ->where('lemma_id', $lemma_id);
            })->groupBy('text_id', 'w_id')->get();
        //dd($texts->toSql());                     
        return sizeof($texts);
    }

    public function dataForCopy($new_lemma)
    {
        $data = $this->featuresToArray();
        $data['lemma'] = $new_lemma;
        $data['lang_id'] = $this->lang_id;
        $data['wordform_dialect_id'] = $this->wordform_dialect_id;
        $data['pos_id'] = $this->pos_id;
        $data['variants'] = $this->variants->pluck('id')->toArray();
        $data['variants'][] = $this->id;
        foreach ($this->phonetics as $phonetic) {
            $data['new_phonetics'][$phonetic->id]['phonetic'] = $phonetic->phonetic;
            $data['new_phonetics'][$phonetic->id]['places'] = $phonetic->places->pluck('id')->toArray();
        }
        /*
"phonetics" => array:1 [▼
    2084 => array:2 [▼
      "phonetic" => "tart΄uda"
      "places" => array:1 [▶]
    ]
  ]
 */
        //dd($data);        
        $count = 0;
        foreach ($this->meanings as $meaning) {
            //dd($meaning->translations);            
            $m["meaning_n"] = $meaning->meaning_n;
            foreach ($meaning->meaningTexts as $meaning_text) {
                $m["meaning_text"][$meaning_text->lang_id] = $meaning_text->meaning_text;
            }
            $m['concepts'] = $meaning->concepts->pluck('id')->toArray();
            $m['places'] = $meaning->places->pluck('id')->toArray();
            foreach ($meaning->meaningRelations as $relation) {
                $m['relation'][$relation->id][] = $relation->pivot->meaning2_id;
            }
            foreach ($meaning->translations as $translation) {
                $m['translation'][$translation->id][] = $translation->pivot->meaning2_id;
            }
            $data["new_meanings"][$count++] = $m;
        }
        return $data;
    }

    /**
     * Search in texts a lemma and all wordforms of the lemma for creating meaning-text links
     * 
     * SQL: select text_id, s_id, w_id, words.id as word_id from words, texts where words.text_id = texts.id and texts.lang_id = 5 and (word like 'olla' OR word like 'olen' OR word like 'on' OR word like 'ollah' OR word like 'olla' OR word like 'en ole') LIMIT 1;
     * SQL: select text_id, s_id, w_id, words.id as word_id from words where text_id in (select id from texts where lang_id = 5) and (word like 'olla' OR word like 'olen' OR word like 'on' OR word like 'ollah' OR word like 'olla' OR word like 'en ole') LIMIT 1;
     * 
     * @return Collection
     */
    public function getWordsForMeanings()
    {
        $lang_id = $this->lang_id;
        $strs = ["word like '" . $this->lemma_for_search . "'"];

        $wordforms = LemmaWordform::whereLemmaId($this->id)
            ->get(['wordform_for_search']);
        foreach ($wordforms as $lw) {
            $strs[] = "word like '" . $lw->wordform_for_search . "'";
        }

        if (!sizeof($strs)) {
            return null;
        }
        $cond = join(' OR ', array_unique($strs));

        $query = "select text_id, s_id, w_id, words.id as word_id from words where"
            . " text_id in (select id from texts where lang_id = " . $lang_id
            . ") and (" . $cond . ")";
        $words = DB::select($query);
        return $words;
    }

    /**
     * Gets sentences for Lemma text examples edition 
     *
     * @return array
     */
    public function sentences()
    {
        $sentences = [];
        $lemma_id = $this->id;

        /*
         * Нужны все значения леммы, а не только те,
         * для которых нашлась строка в meaning_text.
         * Отсутствующая строка трактуется как relevance = 1.
         */
        $meaning_ids = DB::table('meanings')
            ->where('lemma_id', $lemma_id)
            ->lists('id');

        if (!count($meaning_ids)) {
            return $sentences;
        }

        $sentence_rows = DB::table('meaning_text')
            ->select('text_id', 's_id', 'w_id')
            ->whereIn('meaning_id', $meaning_ids)
            ->groupBy('text_id')
            ->groupBy('s_id')
            ->groupBy('w_id')
            ->orderBy('text_id')
            ->orderBy('s_id')
            ->orderBy('w_id')
            ->get();

        $original_order = 0;

        foreach ($sentence_rows as $s) {
            $meaning_rows = DB::table('meaning_text')
                ->select('meaning_id', 'relevance')
                ->where('text_id', $s->text_id)
                ->where('s_id', $s->s_id)
                ->where('w_id', $s->w_id)
                ->whereIn('meaning_id', $meaning_ids)
                ->get();

            $relevance = [];

            foreach ($meaning_rows as $meaning_row) {
                $relevance[$meaning_row->meaning_id] = (int)$meaning_row->relevance;
            }

            /*
             * Сохраняем прежнюю семантику формы:
             * если строки meaning_text для значения нет,
             * это эквивалент relevance = 1.
             */
            foreach ($meaning_ids as $meaning_id) {
                if (!isset($relevance[$meaning_id])) {
                    $relevance[$meaning_id] = 1;
                }
            }

            $sentence = Text::extractSentence($s->text_id, $s->s_id, $s->w_id, $relevance);

            if (!$sentence) {
                continue;
            }

            $sentence['example_status'] = self::getExampleStatus($relevance, $meaning_ids);

            /*
             * Нужен для стабильной сортировки:
             * внутри одной группы оставляем прежний порядок
             * text_id, s_id, w_id.
             */
            $sentence['_original_order'] = $original_order++;

            $sentences[] = $sentence;
        }

        $status_priority = [
            'conflict'  => 0,
            'unchecked' => 1,
            'checked'   => 2,
        ];

        usort($sentences, function ($a, $b) use ($status_priority) {
            $a_priority = $status_priority[$a['example_status']];
            $b_priority = $status_priority[$b['example_status']];

            if ($a_priority == $b_priority) {
                return $a['_original_order'] - $b['_original_order'];
            }

            return $a_priority - $b_priority;
        });

        foreach ($sentences as &$sentence) {
            unset($sentence['_original_order']);
        }
        unset($sentence);

        return $sentences;
    }

    /**
     * Статусы примера:
     *
     * conflict:
     *     два и более значений имеют relevance > 1;
     *
     * checked:
     *     ровно одно значение имеет relevance > 1,
     *     а все прочие имеют relevance = 0;
     *
     * unchecked:
     *     всё остальное, в частности:
     *     - все значения 0 или 1;
     *     - одно значение > 1, но у другого ещё relevance = 1.
     */
    protected static function getExampleStatus(array $relevance, array $meaning_ids)
    {
        $positive_count = 0;
        $undef_count = 0;

        foreach ($meaning_ids as $meaning_id) {
            $value = isset($relevance[$meaning_id])
                ? (int)$relevance[$meaning_id]
                : 1;

            if ($value > 1) {
                $positive_count++;
            } elseif ($value == 1) {
                $undef_count++;
            }
        }

        if ($positive_count > 1) {
            return 'conflict';
        }

        if ($positive_count == 1 && $undef_count == 0) {
            return 'checked';
        }

        return 'unchecked';
    }

    /**
     * Возвращает грамсеты, реально встречающиеся у словоформ в примерах текущей леммы.
     *
     * Оценки relevance не учитываются.
     */
    public function exampleGramsetValues()
    {
        $meaning_ids = $this->meanings()->lists('id');

        if (!count($meaning_ids)) {
            return [];
        }

        $gramset_ids = DB::table('meaning_text as mt')
            ->join('text_wordform as tw', function ($join) {
                $join->on('tw.text_id', '=', 'mt.text_id')
                    ->on('tw.w_id', '=', 'mt.w_id');
            })
            ->join('lemma_wordform as lw', function ($join) {
                $join->on('lw.wordform_id', '=', 'tw.wordform_id');
            })
            ->where('lw.lemma_id', $this->id)
            ->whereIn('mt.meaning_id', $meaning_ids)
            ->whereNotNull('tw.gramset_id')
            ->distinct()
            ->lists('tw.gramset_id');

        if (!count($gramset_ids)) {
            return [];
        }

        $gramset_values = Gramset::getList($this->pos_id, $this->lang_id, true);

        return array_intersect_key($gramset_values, array_flip($gramset_ids));
    }

    /**
     * Возвращает страницу примеров леммы с фильтрами
     * по проверенности и выбранным грамсетам.
     */
    public function sentencesPage($page, $per_page, $show_checked = false,  $search_example_gramsets = [])
    {
        $meaning_ids = DB::table('meanings')
            ->where('lemma_id', $this->id)
            ->lists('id');

        if (!count($meaning_ids)) {
            return [
                'sentences' => [],
                'total' => 0,
                'total_count' => 0,
                'current_page' => 1,
            ];
        }

        $search_example_gramsets = array_values(array_filter(
            array_map('intval', (array)$search_example_gramsets)
        ));

        $meaning_count = count($meaning_ids);

        $positive_sql = 'SUM(CASE WHEN relevance > 1 THEN 1 ELSE 0 END)';

        $undef_sql = 'SUM(CASE WHEN relevance = 1 THEN 1 ELSE 0 END)';

        /*
         * Отсутствующая строка meaning_text считается relevance = 1.
         * Поэтому checked возможен лишь тогда, когда есть строка
         * для каждого значения леммы.
         */
        $checked_sql = '(' . $positive_sql . ' = 1'
            . ' AND ' . $undef_sql . ' = 0'
            . ' AND COUNT(*) = ' . $meaning_count . ')';

        $status_sql = 'CASE
                WHEN ' . $positive_sql . ' > 1 THEN 0
                WHEN ' . $checked_sql . ' THEN 2
                ELSE 1 END';

        /*
         * Базовый запрос намеренно без ORDER BY и LIMIT:
         * он используется для COUNT(*) через подзапрос.
         */
        $sentence_query = DB::table('meaning_text')
            ->select('text_id', 's_id', 'w_id')
            ->whereIn('meaning_id', $meaning_ids);

        /*
        * Считаем все примеры леммы до применения фильтров.
        * Один пример — одна комбинация text_id, s_id и w_id.
        */
        $total_query = clone $sentence_query;

        $total_query->groupBy('text_id')->groupBy('s_id')->groupBy('w_id');

        $total_count_rows = DB::select(
            'SELECT COUNT(*) AS total
                FROM (' . $total_query->toSql() . ') AS all_sentence_rows',
            $total_query->getBindings()
        );

        $total_count = (int)$total_count_rows[0]->total;

        // Фильтруем примеры по грамсетам словоформ текущей леммы.
        if (count($search_example_gramsets)) {
            $gramset_placeholders = implode(', ', array_fill(0, count($search_example_gramsets), '?'));

            $gramset_sql = 'EXISTS (
                    SELECT 1
                    FROM text_wordform AS tw
                    WHERE tw.text_id = meaning_text.text_id
                    AND tw.w_id = meaning_text.w_id
                    AND tw.gramset_id IN (' . $gramset_placeholders . ')
                    AND tw.wordform_id IN (
                        SELECT lw.wordform_id
                        FROM lemma_wordform AS lw
                        WHERE lw.lemma_id = ?
                    )
                )';

            $gramset_bindings = array_values($search_example_gramsets);
            $gramset_bindings[] = $this->id;

            $sentence_query->whereRaw($gramset_sql, $gramset_bindings);
        }

        $sentence_query->groupBy('text_id')->groupBy('s_id')->groupBy('w_id');

        if (!$show_checked) {
            $sentence_query->havingRaw('NOT ' . $checked_sql);
        }

        $count_sql = 'SELECT COUNT(*) AS total FROM (' . $sentence_query->toSql() . ') AS sentence_rows';

        $count_rows = DB::select($count_sql, $sentence_query->getBindings());

        $total = (int)$count_rows[0]->total;

        $last_page = max(1, (int)ceil($total / $per_page));

        $current_page = min(max(1, (int)$page), $last_page);

        /*
         * Теперь добавляем порядок и выбираем только нужную страницу.
         * Здесь get() вернёт максимум $per_page строк, а не 48 тысяч.
         */
        $page_query = clone $sentence_query;

        $sentence_rows = $page_query
            ->selectRaw($status_sql . ' AS status_order')
            ->orderByRaw($status_sql)
            ->orderBy('text_id')->orderBy('s_id')->orderBy('w_id')
            ->skip(($current_page - 1) * $per_page)
            ->take($per_page)->get();

        if (!count($sentence_rows)) {
            return [
                'sentences' => [],
                'total' => $total,
                'total_count' => $total_count,
                'current_page' => $current_page,
            ];
        }

        $relevance_by_key = $this->pageRelevance($sentence_rows, $meaning_ids);

        $sentences = [];

        foreach ($sentence_rows as $sentence_row) {
            $sentence_key = $this->sentenceKey($sentence_row->text_id, $sentence_row->s_id, $sentence_row->w_id);

            $relevance = isset($relevance_by_key[$sentence_key]) ? $relevance_by_key[$sentence_key] : [];

            foreach ($meaning_ids as $meaning_id) {
                if (!isset($relevance[$meaning_id])) {
                    $relevance[$meaning_id] = 1;
                }
            }

            $sentence = Text::extractSentence($sentence_row->text_id, $sentence_row->s_id, $sentence_row->w_id, $relevance);

            if (!$sentence) {
                continue;
            }

            /*
             * Оставляем PHP-проверку статуса как страховку:
             * SQL отвечает за выбор страницы и порядок,
             * PHP — за окончательное значение в массиве шаблона.
             */
            $sentence['example_status'] = self::getExampleStatus($relevance, $meaning_ids);

            $sentences[] = $sentence;
        }

        return [
            'sentences' => $sentences,
            'total' => $total,
            'total_count' => $total_count,
            'current_page' => $current_page,
        ];
    }

    protected function pageRelevance($sentence_rows, $meaning_ids)
    {
        $relevance_rows = DB::table('meaning_text')
            ->select(
                'text_id',
                's_id',
                'w_id',
                'meaning_id',
                'relevance'
            )
            ->whereIn('meaning_id', $meaning_ids)
            ->where(function ($query) use ($sentence_rows) {
                foreach ($sentence_rows as $sentence_row) {
                    $query->orWhere(function ($query) use ($sentence_row) {
                        $query->where('text_id', $sentence_row->text_id)
                            ->where('s_id', $sentence_row->s_id)
                            ->where('w_id', $sentence_row->w_id);
                    });
                }
            })
            ->get();

        $relevance_by_key = [];

        foreach ($relevance_rows as $relevance_row) {
            $sentence_key = $this->sentenceKey(
                $relevance_row->text_id,
                $relevance_row->s_id,
                $relevance_row->w_id
            );

            $relevance_by_key[$sentence_key][$relevance_row->meaning_id]
                = (int)$relevance_row->relevance;
        }

        return $relevance_by_key;
    }

    protected function sentenceKey($text_id, $s_id, $w_id)
    {
        return $text_id . '_' . $s_id . '_' . $w_id;
    }

    public function firstDialect()
    {
        $dialect_id = Lang::mainDialectByID($this->lang_id);
        return Dialect::find($dialect_id);
        //        return Dialect::where('lang_id', $this->lang_id)->orderBy('sequence_number')->first();
    }

    /**
     * 
     * @param String $wordform
     * @return string
     */
    public function affixForWordform($wordform)
    {
        /*                $wordform_comp = preg_split("/\s/", $wordform->wordform); we don't take analytic forms
                $last_comp = array_pop($wordform_comp);
                if (preg_match("/^".$stem."(.*)$/u", $last_comp, $regs)) { */
        if (preg_match("/\s/", $wordform)) {
            return NULL;
        }
        if (!$this->reverseLemma) {
            return NULL;
        }
        $stem = $this->reverseLemma->stem;
        if (!$stem) {
            return NULL;
        }
        $stem = preg_replace('/\|\|/', '', $stem);
        if (preg_match("/^" . $stem . "(.*)$/u", $wordform, $regs)) {
            return $regs[1] ?? '';
        }
        return '#';
    }

    public function meaningIdsToList()
    {
        $out = [];
        foreach ($this->meanings as $meaning) {
            $out[] = $meaning->id;
        }
        return join(',', $out);
    }

    public function isExistWordforms($gramset_id, $dialect_id, $wordform_id)
    {
        $exist_wordforms = $this->wordforms()
            ->wherePivot('gramset_id', $gramset_id)
            ->wherePivot('dialect_id', $dialect_id)
            ->wherePivot('wordform_id', $wordform_id);
        return $exist_wordforms->count();
    }

    public function meaningsWithLabel($label_id)
    {
        return $this->meanings()->whereIn('id', function ($q) use ($label_id) {
            $q->select('meaning_id')->from('label_meaning')
                ->whereLabelId($label_id);
        })->get();
    }

    public function meaningsWithoutLabel($label_id)
    {
        return $this->meanings()->whereNotIn('id', function ($q) use ($label_id) {
            $q->select('meaning_id')->from('label_meaning')
                ->whereLabelId($label_id);
        })->get();
    }

    public function getMultilangMeaningTexts()
    {
        $meanings = [];
        foreach ($this->meanings as $meaning_obj) {
            $meanings[] = $meaning_obj->getMultilangMeaningTextsStringLocale();
        }
        return $meanings;
    }

    /**
     * get all interpretation for lemma ID and current language
     * 
     * @param int $lemma_id
     * @return array
     */
    public static function meaningTextsForId($lemma_id)
    {
        $lemma = self::find($lemma_id);
        if (!$lemma) {
            return;
        }
        $meanings = [];
        foreach ($lemma->meanings as $meaning_obj) {
            $meanings[] = $meaning_obj->getMultilangMeaningTextsStringLocale();
        }
        return $meanings;
    }

    public function getLangMeaningTexts($lang_code)
    {
        $meanings = [];
        foreach ($this->meanings as $meaning_obj) {
            $meanings[] = $meaning_obj->getMultilangMeaningTextsString($lang_code);
        }
        return $meanings;
    }

    public function getMeaningText($meaning_n, $lang_code)
    {
        $meaning = $this->meanings()->whereMeaningN($meaning_n)->first();
        if (!$meaning) {
            return;
        }
        //dd($meaning->meaningTexts()->whereLangId(Lang::getIDByCode($lang_code))->first());        
        return $meaning->meaningTexts()->whereLangId(Lang::getIDByCode($lang_code))->first();
    }

    public function getFrequencyInCorpus()
    {
        $lemma_id = $this->id;
        return Word::whereIn('id', function ($q) use ($lemma_id) {
            $q->select('word_id')->from('meaning_text')
                ->where('relevance', '>', 0)
                ->whereIn('meaning_id', function ($q2) use ($lemma_id) {
                    $q2->select('id')->from('meanings')
                        ->whereLemmaId($lemma_id);
                });
        })->count();
    }

    public function getWordformsForTest($dialect_id)
    {
        $wordforms = [];
        $lang_id = $this->lang_id;
        $pos_id = $this->pos_id;
        $gramsets = Grammatic::getListForAutoComplete($lang_id, $pos_id);
        //dd($gramsets);        
        foreach ($gramsets as $gramset_id) {
            $wordform_coll = $this->wordformsByGramsetDialect($gramset_id, $dialect_id);
            if (sizeof($wordform_coll) > 1) {
                $tmp = [];
                foreach ($wordform_coll as $w) {
                    $tmp[] = $w->wordform;
                }
                $wordforms[$gramset_id] = join(', ', $tmp);
            } else {
                $wordforms[$gramset_id] = isset($wordform_coll[0]) ? $wordform_coll[0]->wordform : '';
            }
        }
        //var_dump($wordforms);        
        return $wordforms;
    }

    public function stemAffixForm()
    {
        if (!$this->reverseLemma || !$this->reverseLemma->stem) {
            return $this->lemma;
        }
        return  $this->reverseLemma->stem .
            ($this->reverseLemma->affix ? '|' . $this->reverseLemma->affix : '');
    }

    public function dictForm()
    {
        $out = $this->stemAffixForm();
        //dd($out);        
        $dialect_id = $this->lang->mainDialect();
        if (!$this->reverseLemma || !$this->reverseLemma->stem || !$dialect_id) {  //|| !in_array($this->lang_id, [1,4,5])
            return $out;
        }
        $max_stem = preg_replace("/\|\|/", '', $this->reverseLemma->stem);
        $gramsets = Gramset::dictionaryGramsets($this->pos_id, $this->features->number ?? NULL, $this->lang_id);
        if (!$gramsets || !is_array($gramsets) || sizeof($gramsets) < 2) {
            return $out;
        }

        array_pop($gramsets);
        //dd($gramsets);        
        $wordforms = [];
        foreach ($gramsets as $gramset_id) {
            $wforms = $this->wordformsByGramsetDialect($gramset_id, $dialect_id);
            //print "<p>w:".$w[0]->wordform."</p>";            
            if (!$wforms || !isset($wforms[0])) {
                return $out;
            }
            $tmp = [];
            foreach ($wforms as $w) {
                if (!preg_match("/^" . $max_stem . "(.*)$/u", $w->wordform, $regs)) {
                    return $out;
                } else {
                    $tmp[] = isset($regs[1]) ? '-' . $regs[1] : '';
                }
            }
            $wordforms[$gramset_id] = join('/', $tmp);
        }
        return $out . Grammatic::templateFromWordforms($wordforms, $this->lang_id, $this->pos_id, $this->features->number ?? NULL); //" (".join(', ',$wordforms).")";        
    }

    public function getStemAffixByStems()
    {
        if (!$this->isChangeable()) {
            return [$this->lemma, null];
        }

        $max_stem = $this->lemma;
        $stems = [];
        foreach ($this->getWordformDialectIds() as $dialect_id) {
            $stems_for_max = $stems = $this->getBases($dialect_id);
            $this->updateBases($stems, $dialect_id);

            if ($this->lang_id == 1 && $this->pos_id == PartOfSpeech::getVerbID()) {
            }
            $stems_for_max = array_slice($stems, 0, 5);
            list($max_stem) = Grammatic::maxStem(array_merge([$max_stem], $stems_for_max));
        }
        if (preg_match("/^" . $max_stem . "(.*)/u", $this->lemma, $regs)) {
            $affix = $regs[1];
        } else {
            $affix = false;
        }
        return [$max_stem, $affix];
    }

    public function getStemAffixByWordforms()
    {
        if (!$this->isChangeable()) {
            return [$this->lemma, null];
        }

        $wordforms = [$this->lemma];
        foreach ($this->wordforms()->whereNotNull('gramset_id')->get() as $wordform) {
            if (!preg_match("/\s/", $wordform->wordform)) {
                $wordforms[] = $wordform->wordform;
            }
        }
        //dd((array)$wordforms);            
        list($max_stem) = Grammatic::maxStem($wordforms);
        //dd($max_stem);            
        if (preg_match("/^" . $max_stem . "(.*)/u", $this->lemma, $regs)) {
            $affix = !empty($regs[1]) ? $regs[1] : '';
        } else {
            $affix = false;
        }
        return [$max_stem, $affix];
    }

    /*
     * Important parameter for wordform generation
     * number for nominals OR impersonal for verbs
     * 
     */
    public function getNameNum()
    {
        if ($this->pos->isVerb()) {
            return ($this->features && $this->features->impersonal) ? 1 : null;
        } else {
            return ($this->features && $this->features->number) ? Grammatic::nameNumFromNumberField($this->features->number) : null;
        }
    }

    public static function selectFromMeaningText($search_dialect = null)
    {
        $builder = Lemma::join('meanings', 'lemmas.id', '=', 'meanings.lemma_id')
            ->join('meaning_text', 'meanings.id', '=', 'meaning_text.meaning_id')
            ->where('relevance', '>', 0);
        if ($search_dialect) {
            $builder->whereIn('text_id', function ($q) use ($search_dialect) {
                $q->select('text_id')->from('dialect_text')
                    ->whereDialectId($search_dialect);
            });
        }
        return $builder;
    }

    /**
     * builder for extraction of lemmas having w_count wordforms
     * 
     * @param int $lang_id
     * @param int $pos_id
     * @param int $w_count
     * @return type
     */
    public static function lemmasWithWordformsByCount($lang_id, $pos_id, $w_count)
    {
        return $lemmas = Lemma::where('lang_id', $lang_id)
            ->where('pos_id', $pos_id)
            ->whereIn('id', function ($query) use ($w_count) {
                $query->select('lemma_id')->from('lemma_wordform')
                    ->groupBy('lemma_id')
                    ->havingRaw('count(*) = ?', [$w_count]);
            });
    }

    public static function findOrCreate($lemma, $pos_id, $lang_id, $interpretation)
    {
        $lemmas = self::where('lemma', 'like', $lemma)
            ->wherePosID($pos_id)
            ->get();
        if (!$lemmas || sizeof($lemmas) == 0) {
            $lemma_obj = self::store($lemma, $pos_id, $lang_id);
        } elseif (sizeof($lemmas) > 1) {
            // выбрать по значению или создать новую            
        } else {
            // проверить значение            
        }
    }

    public function getMeaningTexts()
    {
        $meaning_texts = [];
        $meanings = $this->meanings;
        $langs_for_meaning = Lang::getListWithPriority($this->lang_id);

        foreach ($meanings as $meaning) {
            foreach ($langs_for_meaning as $lang_id => $lang_text) {
                $meaning_text_obj = MeaningText::where('lang_id', $lang_id)->where('meaning_id', $meaning->id)->first();
                if ($meaning_text_obj) {
                    $meaning_texts[$meaning->id][$lang_text] = $meaning_text_obj->meaning_text;
                }
            }
        }
        return $meaning_texts;
    }

    public function getMeaningRelations()
    {
        $meanings_relations = [];

        foreach ($this->meanings as $meaning) {
            $meaning_relations = $meaning->getLemmaRelations();

            if ($meaning_relations !== null) {
                $meanings_relations[$meaning->id] = $meaning_relations;
            }
        }
        return $meanings_relations;
    }

    public function getMeaningTranslations()
    {
        $translation_values = [];
        $meanings = $this->meanings;
        $langs_for_meaning = Lang::getListWithPriority($this->lang_id);

        foreach ($meanings as $meaning) {
            foreach ($langs_for_meaning as $l_id => $lang_text) {
                $meaning_translations = $meaning->translations()->wherePivot('lang_id', $l_id)->get();
                if ($meaning_translations) {
                    foreach ($meaning_translations as $meaning_translation) {
                        $meaning2_id = $meaning_translation->pivot->meaning2_id;
                        $meaning2_obj = Meaning::find($meaning2_id);
                        $translation_lemma_obj = $meaning2_obj->lemma;
                        $translation_lemma = $translation_lemma_obj->lemma;
                        $translation_values[$meaning->id][$lang_text][$translation_lemma_obj->id]
                            = [
                                'lemma' => $translation_lemma,
                                'meaning' => $meaning2_obj->getMultilangMeaningTextsString()
                            ];
                    }
                }
            }
        }
        return $translation_values;
    }

    public function searchWord($search_w, $limit = null)
    {
        $wordforms = $this->wordforms()
            ->where('lemma_wordform.wordform_for_search', 'rlike', $search_w)
            ->pluck('wordform')->toArray();
        $size = sizeof($wordforms);
        if ($limit) {
            $wordforms = array_slice($wordforms, 0, $limit);
        }
        return join(', ', $wordforms) . ($limit && $size > $limit ? ', ...' : '');
    }

    public static function simpleSearch(string $word)
    {
        $word = Grammatic::toSearchForm(preg_replace("/\|/", '', $word));
        return
            self::whereIn('id', function ($q) use ($word) {
                $q->select('lemma_id')->from('lemma_wordform')
                    ->whereIn('wordform_id', function ($q2) use ($word) {
                        $q2->select('id')->from('wordforms')
                            ->where('wordform_for_search', 'rlike', $word);
                    });
            })->orWhereIn('id', function ($q) use ($word) {
                $q->select('lemma_id')->from('meanings')
                    ->whereIn('id', function ($q2) use ($word) {
                        $q2->select('meaning_id')->from('meaning_texts')
                            ->where('meaning_text', 'rlike', $word);
                    });
            });
    }
    /*    
    public static function totalCount(){
        return self::count();
    }*/

    /**
     * Gets Delete link created in a view
     * Generates a CSRF token and put it inside a custom data-delete attribute
     * @param bool $is_button Is this button or link?
     */
    /*    public function buttonDelete($is_button=true)
    {
//        $format = '<a href="%s" data-toggle="tooltip" data-delete="%s" title="%s" class="btn btn-default"><i class="fa fa-trash-o"></i></a>';
        $format = '<a href="%s" data-toggle="tooltip" data-delete="%s" title="%s"';
        if ($is_button) {
            $format .= ' class="btn btn-xs btn-danger"';
        }
        $format .= '>%s</a>';
        $link = URL::route('lemma.destroy', ['id' => $this->id]);
        $token = csrf_token();
        $title = trans('messages.delete');
        return sprintf($format, $link, $token, $title, $title);
    }
 * 
 */
}
