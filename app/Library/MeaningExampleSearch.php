<?php

namespace App\Library;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

use App\Models\Dict\Meaning;

class MeaningExampleSearch
{
    protected $source;
    protected $partner;
    protected $options;

    /**
     * Задаёт исходное значение, необязательного партнёра и условия поиска.
     */
    public function __construct(Meaning $source, ?Meaning $partner = null, array $options = [])
    {
        $this->source = $source;
        $this->partner = $partner;

        $this->options = array_merge([
            'corpus_ids' => [],
            'distance_from' => -1,
            'distance_to' => 1,
            'example_status' => 'all',
            'partner_category_ids' => [],
            'partner_gramset_ids' => [],
            'partner_pos_id' => 0,
            'partner_threshold' => 0,
            'same_gramset' => true,
            'source_gramset_ids' => [],
            'source_threshold' => 0,
            'whole_sentence' => false,
        ], $options);

        $this->validateOptions();

        if ($partner && (int) $source->lemma->lang_id !== (int) $partner->lemma->lang_id) {
            throw new \InvalidArgumentException('Source and partner meanings must have the same language.');
        }
    }

    /**
     * Проверяет пороги relevance, расстояние и режим согласования.
     */
    protected function validateOptions()
    {
        if (!in_array($this->options['example_status'], ['all', 'unreviewed', 'attached', 'rejected'], true)) {
            throw new \InvalidArgumentException('Invalid example status.');
        }
        foreach (['source_threshold', 'partner_threshold'] as $field) {
            if (!in_array($this->options[$field], [0, 1], true)) {
                throw new \InvalidArgumentException($field . ' must be integer 0 or 1.');
            }
        }

        foreach (['distance_from', 'distance_to'] as $field) {
            if (!is_int($this->options[$field])) {
                throw new \InvalidArgumentException($field . ' must be an integer.');
            }
        }

        if ($this->options['distance_from'] > $this->options['distance_to']) {
            throw new \InvalidArgumentException('distance_from must not exceed distance_to.');
        }

        foreach (['same_gramset', 'whole_sentence'] as $field) {
            if (!is_bool($this->options[$field])) {
                throw new \InvalidArgumentException(
                    $field . ' must be a boolean.'
                );
            }
        }

        foreach (['source_gramset_ids',  'partner_gramset_ids', 'corpus_ids'] as $field) {
            $this->options[$field] = MeaningExampleFilters::ids($this->options[$field], $field);
        }
    }

    /**
     * Строит запрос употреблений одного значения или пар употреблений.
     */
    public function query()
    {
        $query = $this->sourceQuery();

        if ($this->hasPartnerFilter()) {
            $query = $this->addPartner($query);

            if ($this->options['same_gramset']) {
                $query = $this->applyCommonGramset($query, true);
            }
        }

        return $this->applyExampleStatus($query);
    }

    /**
     * Фильтрует решения по конкретной паре употреблений.
     * Без выбранного партнёра не ограничивает поиск.
     */
    protected function applyExampleStatus(Builder $query)
    {
        $status = $this->options['example_status'];

        if (!$this->hasPartnerFilter() || $status === 'all') {
            return $query;
        }

        $sql = 'SELECT 1 FROM collocation_examples AS ce
        JOIN collocations AS c ON c.id = ce.collocation_id
        WHERE c.meaning_id = ?
            AND c.collocate_meaning_id = mt2.meaning_id
            AND ce.text_id = w1.text_id
            AND ce.source_w_id = w1.w_id
            AND ce.partner_w_id = w2.w_id';

        $bindings = [(int)$this->source->id];

        if ($status === 'unreviewed') {
            return $query->whereRaw('NOT EXISTS (' . $sql . ')', $bindings);
        }

        $sql .= ' AND ce.status = ?';
        $bindings[] = $status;

        return $query->whereRaw('EXISTS (' . $sql . ')', $bindings);
    }

    /**
     * Строит общую выборку употреблений исходного значения.
     */
    protected function sourceQuery()
    {
        $query = DB::table('meaning_text as mt1')
            ->join('words as w1', function ($join) {
                $join->on('w1.id', '=', 'mt1.word_id')
                    ->on('w1.text_id', '=', 'mt1.text_id')
                    ->on('w1.s_id', '=', 'mt1.s_id')
                    ->on('w1.w_id', '=', 'mt1.w_id');
            })
            ->join('sentences as s', 's.id', '=', 'w1.sentence_id')
            ->where('mt1.meaning_id', $this->source->id)
            ->where(
                'mt1.relevance',
                '>',
                $this->options['source_threshold']
            )
            ->select([
                's.id as sentence_id',
                's.text_id',
                's.s_id',
                'w1.id as source_word_id',
                'w1.w_id as source_w_id',
                'w1.word as source_word',
                'w1.word_number as source_position',
                'mt1.relevance as source_relevance',
            ]);
        return (new MeaningExampleFilters())->apply(
            $query,
            $this->source->lemma_id,
            $this->options['source_gramset_ids'],
            $this->options['corpus_ids']
        );
    }

    protected function hasPartnerFilter()
    {
        return $this->partner !== null || $this->options['partner_pos_id'] > 0
            || !empty($this->options['partner_category_ids']);
    }

    protected function partnerOccurrencesQuery(Builder $query)
    {
        $query = $this->addNeighbourWords($query)
            ->join('meanings as m2', 'm2.id', '=', 'mt2.meaning_id')
            ->join('lemmas as l2', 'l2.id', '=', 'm2.lemma_id')
            ->where('l2.lang_id', $this->source->lemma->lang_id);

        if ($this->options['partner_pos_id'] > 0) {
            $query->where('l2.pos_id', $this->options['partner_pos_id']);
        }

        $category_ids = $this->options['partner_category_ids'];
        if ($category_ids) {
            $query->whereIn('mt2.meaning_id', function ($query) use ($category_ids) {
                $query->select('cm.meaning_id')->from('concept_meaning as cm')
                    ->join('concepts as c', 'c.id', '=', 'cm.concept_id')
                    ->whereIn('c.concept_category_id', $category_ids);
            });
        }

        return $this->applyPartnerGramsets($query, true);
    }

    protected function addPartner(Builder $query)
    {
        $query = $this->partnerOccurrencesQuery($query);

        if ($this->partner !== null) {
            $query->where('mt2.meaning_id', $this->partner->id);
        }

        return $query->addSelect('mt2.meaning_id as partner_meaning_id');
    }

    /**
     * Присоединяет другие употребления в том же предложении.
     * При выключенном whole_sentence ограничивает их расстоянием.
     */
    protected function addNeighbourWords(Builder $query)
    {
        $query = $query
            ->join('words as w2', function ($join) {
                $join->on('w2.sentence_id', '=', 'w1.sentence_id')
                    ->on('w2.text_id', '=', 'w1.text_id')
                    ->on('w2.s_id', '=', 'w1.s_id')
                    ->on('w2.id', '<>', 'w1.id');
            })
            ->join('meaning_text as mt2', function ($join) {
                $join->on('mt2.word_id', '=', 'w2.id')
                    ->on('mt2.text_id', '=', 'w2.text_id')
                    ->on('mt2.s_id', '=', 'w2.s_id')
                    ->on('mt2.w_id', '=', 'w2.w_id');
            })
            ->where(
                'mt2.relevance',
                '>',
                $this->options['partner_threshold']
            );

        if (!$this->options['whole_sentence']) {
            $query->whereRaw(
                'w2.word_number - w1.word_number BETWEEN ? AND ?',
                [
                    $this->options['distance_from'],
                    $this->options['distance_to'],
                ]
            );
        }

        return $query
            ->addSelect([
                'w2.id as partner_word_id',
                'w2.w_id as partner_w_id',
                'w2.word as partner_word',
                'w2.word_number as partner_position',
                'mt2.relevance as partner_relevance',
            ])
            ->selectRaw(
                'w2.word_number - w1.word_number as distance'
            );
    }

    /**
     * Проверяет совместимость форм выбранного партнёра или кандидата.
     */
    protected function applyCommonGramset(Builder $query, $for_candidates = false)
    {
        $partner_condition = $for_candidates ? 'lw2.lemma_id = m2.lemma_id' : 'lw2.lemma_id = ?';

        $bindings = [$this->source->lemma_id];

        if (!$for_candidates) {
            $bindings[] = $this->partner->lemma_id;
        }

        $gramset_condition = '';
        $gramset_ids = $this->options['source_gramset_ids'];

        if ($gramset_ids) {
            $placeholders = implode(', ', array_fill(0, count($gramset_ids), '?'));
            $gramset_condition = ' AND tw1.gramset_id IN (' . $placeholders . ')';
            $bindings = array_merge($bindings, $gramset_ids);
        }

        $partner_gramset_ids = $this->options['partner_gramset_ids'];

        if ($partner_gramset_ids) {
            $placeholders = implode(', ', array_fill(0, count($partner_gramset_ids), '?'));
            $gramset_condition .= ' AND tw2.gramset_id IN (' . $placeholders . ')';
            $bindings = array_merge($bindings, $partner_gramset_ids);
        }

        return $query->whereRaw('EXISTS (SELECT 1 FROM text_wordform AS tw1
                JOIN lemma_wordform AS lw1 ON lw1.wordform_id = tw1.wordform_id AND lw1.gramset_id = tw1.gramset_id
                JOIN text_wordform AS tw2 ON tw2.gramset_id = tw1.gramset_id
                JOIN lemma_wordform AS lw2 ON lw2.wordform_id = tw2.wordform_id AND lw2.gramset_id = tw2.gramset_id
                WHERE tw1.word_id = w1.id
                    AND tw2.word_id = w2.id
                    AND tw1.relevance > 0
                    AND tw2.relevance > 0
                    AND lw1.lemma_id = ?
                    AND ' . $partner_condition . $gramset_condition . ')', $bindings);
    }

    /**
     * Возвращает число совпадений и разных предложений.
     *
     * Совпадение — употребление source либо пара source + partner.
     *
     * @return array
     */
    public function statistics()
    {
        $query = $this->query();

        return [
            'matches' => (clone $query)->count(),
            'sentences' => (clone $query)
                ->distinct()
                ->count('s.id'),
        ];
    }

    /**
     * Возвращает ограниченную диагностическую выборку по оценке source.
     *
     * @return \Illuminate\Support\Collection
     */
    public function samples($limit = 5)
    {
        $limit = max(1, min(100, (int) $limit));

        $query = $this->query()
            ->addSelect('s.text_xml')
            ->orderBy('mt1.relevance', 'desc')
            ->orderBy('s.id')
            ->orderBy('w1.word_number')
            ->orderBy('w1.id');

        if ($this->hasPartnerFilter()) {
            $query->orderBy('w2.word_number')
                ->orderBy('w2.id');
        }

        $samples = [];

        foreach ($query->take($limit)->get() as $row) {
            $sample = (array) $row;
            $sample['sentence'] = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $sample['text_xml'])));
            unset($sample['text_xml']);
            $samples[] = $sample;
        }

        return collect($samples);
    }

    /**
     * Возвращает страницу уникальных предложений.
     *
     * Порядок: максимальная оценка подходящего source, затем ID предложения.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function paginateSentences(
        $per_page = 20,
        $page = null,
        $page_name = 'page'
    ) {
        $per_page = max(1, min(100, (int) $per_page));

        if ($page === null) {
            $page = Paginator::resolveCurrentPage($page_name);
        }

        $page = max(1, (int) $page);

        $total = (int) $this->query()
            ->distinct()
            ->count('s.id');
        $last_page = max(1, (int) ceil($total / $per_page));
        $page = min($page, $last_page);

        $rows = $this->query()
            ->select([
                's.id as sentence_id',
                's.text_id',
                's.s_id',
            ])
            ->selectRaw('MAX(mt1.relevance) as source_relevance')
            ->selectRaw('COUNT(*) as match_count')
            ->groupBy('s.id')
            ->groupBy('s.text_id')
            ->groupBy('s.s_id')
            ->orderBy('source_relevance', 'desc')
            ->orderBy('s.id')
            ->skip(($page - 1) * $per_page)
            ->take($per_page)
            ->get();

        return new LengthAwarePaginator(
            $this->loadSentencePage($rows),
            $total,
            $per_page,
            $page,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => $page_name,
            ]
        );
    }

    /**
     * Загружает тексты и все совпадения для предложений выбранной страницы.
     *
     * @return array
     */
    protected function loadSentencePage($rows)
    {
        $items = [];
        $sentence_ids = [];

        foreach ($rows as $row) {
            $sentence_id = (int) $row->sentence_id;

            $sentence_ids[] = $sentence_id;

            $items[$sentence_id] = [
                'sentence_id' => $sentence_id,
                'text_id' => (int) $row->text_id,
                's_id' => (int) $row->s_id,
                'source_relevance' => (int) $row->source_relevance,
                'match_count' => (int) $row->match_count,
                'matches' => [],
                'linked_w_ids' => [],
                'text_xml' => '',
                'sentence' => '',
                'word_positions' => [],
            ];
        }

        if (!$sentence_ids) {
            return [];
        }

        $position_rows = DB::table('words')
            ->whereIn('sentence_id', $sentence_ids)
            ->select([
                'sentence_id',
                'w_id',
                'word_number',
            ])
            ->get();

        foreach ($position_rows as $word) {
            if ($word->word_number === null) {
                continue;
            }

            $sentence_id = (int) $word->sentence_id;
            $w_id = (int) $word->w_id;

            $items[$sentence_id]['word_positions'][$w_id] =
                (int) $word->word_number;
        }

        $linked_words = DB::table('meaning_text as mt')
            ->join('words as w', function ($join) {
                $join->on('w.id', '=', 'mt.word_id')
                    ->on('w.text_id', '=', 'mt.text_id')
                    ->on('w.s_id', '=', 'mt.s_id')
                    ->on('w.w_id', '=', 'mt.w_id');
            })
            ->whereIn('w.sentence_id', $sentence_ids)
            ->where('mt.relevance', '>', 0)
            ->select([
                'w.sentence_id',
                'w.w_id',
            ])
            ->distinct()
            ->get();

        foreach ($linked_words as $word) {
            $sentence_id = (int) $word->sentence_id;
            $items[$sentence_id]['linked_w_ids'][] = (int) $word->w_id;
        }

        $sentences = DB::table('sentences')
            ->whereIn('id', $sentence_ids)
            ->select(['id', 'text_xml'])
            ->get();

        foreach ($sentences as $sentence) {
            $sentence_id = (int) $sentence->id;
            $text_xml = (string) $sentence->text_xml;
            $items[$sentence_id]['text_xml'] = $text_xml;
            $items[$sentence_id]['sentence'] = trim(preg_replace('/\s+/u', ' ', strip_tags($text_xml)));
        }

        $matches_query = $this->query()
            ->whereIn('s.id', $sentence_ids)
            ->orderBy('s.id')
            ->orderBy('mt1.relevance', 'desc')
            ->orderBy('w1.word_number')
            ->orderBy('w1.id');

        if ($this->hasPartnerFilter()) {
            $matches_query->orderBy('w2.word_number')
                ->orderBy('w2.id');
        }

        foreach ($matches_query->get() as $match) {
            $sentence_id = (int) $match->sentence_id;
            $items[$sentence_id]['matches'][] = (array) $match;
        }

        return (new MeaningExampleData($this->source->id))
            ->prepare(array_values($items));
    }

    /**
     * Возвращает уникальные значения соседних слов для выбора партнёра.
     */
    public function partnerMeaningsQuery()
    {
        $query = $this->partnerOccurrencesQuery($this->sourceQuery());

        if ($this->options['same_gramset']) {
            $query = $this->applyCommonGramset($query, true);
        }

        return $query->select([
            'm2.id as meaning_id',
            'l2.id as lemma_id',
            'l2.lemma',
            'm2.meaning_n'
        ])
            ->distinct();
    }

    /**
     * Строит сводку значений-партнёров по текущим условиям поиска.
     * Проверенность относится к значению партнёра.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    public function collocationCandidatesQuery($partner_pos_id = 0)
    {
        if ($this->partner !== null) {
            throw new \LogicException('Candidate search requires an unspecified partner.');
        }

        $query = $this->partnerMeaningsQuery();

        if ($partner_pos_id) {
            $query->where('l2.pos_id', (int) $partner_pos_id);
        }

        return $query->select([
            'm2.id as meaning_id',
            'l2.id as lemma_id',
            'l2.lemma',
            'm2.meaning_n',
        ])
            ->selectRaw('COUNT(DISTINCT s.id) as sentences')
            ->selectRaw('COUNT(DISTINCT s.text_id) as texts')
            ->selectRaw('COUNT(DISTINCT CASE WHEN mt2.relevance > 1 THEN s.id END) as checked_sentences')
            ->selectRaw('COUNT(DISTINCT CASE WHEN mt2.relevance = 1 THEN s.id END) as unchecked_sentences')
            ->groupBy('m2.id')
            ->groupBy('l2.id')
            ->groupBy('l2.lemma')
            ->groupBy('m2.meaning_n');
    }

    /**
     * Считает разные значения партнёров без расчёта их статистики.
     */
    public function countCollocationCandidates($partner_pos_id = 0)
    {
        $query = $this->partnerMeaningsQuery();

        if ($partner_pos_id) {
            $query->where('l2.pos_id', (int) $partner_pos_id);
        }

        return (int) $query->distinct()->count('m2.id');
    }

    /**
     * Возвращает страницу кандидатов с общим числом и пагинатором.
     *
     * @return array
     */
    public function collocationCandidatesPage($per_page = 25, $page = 1, $partner_pos_id = 0)
    {
        $per_page = max(1, min(100, (int) $per_page));

        $total = $this->countCollocationCandidates($partner_pos_id);
        $last_page = max(1, (int) ceil($total / $per_page));
        $page = max(1, min($last_page, (int) $page));

        $rows = $this->collocationCandidatesQuery($partner_pos_id)
            ->orderBy('l2.lemma')
            ->orderBy('l2.id')
            ->orderBy('m2.meaning_n')
            ->orderBy('m2.id')
            ->skip(($page - 1) * $per_page)
            ->take($per_page)
            ->get();

        $items = [];

        foreach ($rows as $row) {
            $items[] = [
                'meaning_id' => (int) $row->meaning_id,
                'lemma_id' => (int) $row->lemma_id,
                'lemma' => $row->lemma,
                'meaning_n' => (int) $row->meaning_n,
                'sentences' => (int) $row->sentences,
                'texts' => (int) $row->texts,
                'checked_sentences' =>
                (int) $row->checked_sentences,
                'unchecked_sentences' =>
                (int) $row->unchecked_sentences,
            ];
        }

        $recorded = [];

        if ($items) {
            $meaning_ids = array_column($items, 'meaning_id');

            $collocations = DB::table('collocations')
                ->where('meaning_id', $this->source->id)
                ->whereIn('collocate_meaning_id', $meaning_ids)
                ->select(['id', 'collocate_meaning_id'])
                ->distinct()
                ->get();

            foreach ($collocations as $collocation) {
                $recorded[(int) $collocation->collocate_meaning_id] = (int) $collocation->id;
            }
        }

        foreach ($items as &$item) {
            $item['recorded'] = isset($recorded[$item['meaning_id']]);
            $item['collocation_id'] = $recorded[$item['meaning_id']] ?? null;
        }

        unset($item);

        return [
            'items' => $items,
            'total' => $total,
            'has_more' => $page < $last_page,
            'page' => $page,
            'per_page' => $per_page,
            'last_page' => $last_page,
            'paginator' => new LengthAwarePaginator(
                $items,
                $total,
                $per_page,
                $page,
                ['path' => Paginator::resolveCurrentPath()]
            ),
        ];
    }

    /**
     * Ограничивает формы выбранного партнёра или кандидата.
     */
    protected function applyPartnerGramsets(Builder $query, $for_candidates = false)
    {
        $ids = $this->options['partner_gramset_ids'];

        if (!$ids) {
            return $query;
        }

        $partner_condition = $for_candidates ? 'lwpg.lemma_id = m2.lemma_id' : 'lwpg.lemma_id = ?';
        $bindings = $for_candidates ? [] : [(int) $this->partner->lemma_id];
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $bindings = array_merge($bindings, $ids);

        return $query->whereRaw(
            'EXISTS (SELECT 1
            FROM text_wordform AS twpg
            JOIN lemma_wordform AS lwpg
                ON lwpg.wordform_id = twpg.wordform_id
                AND lwpg.gramset_id = twpg.gramset_id
            WHERE twpg.word_id = w2.id
                AND twpg.text_id = w2.text_id
                AND twpg.w_id = w2.w_id
                AND twpg.relevance > 0
                AND ' . $partner_condition . '
                AND twpg.gramset_id IN (' . $placeholders . '))',
            $bindings
        );
    }
}
