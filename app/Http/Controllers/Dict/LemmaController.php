<?php

namespace App\Http\Controllers\Dict;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Response;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

use App\Library\Grammatic;
use App\Library\MeaningExamplePreview;
use App\Models\User;
use App\Models\Corpus\MeaningTextRel;
use App\Models\Corpus\Place;
use App\Models\Corpus\SentenceFragment;
use App\Models\Corpus\SentenceTranslation;
use App\Models\Dict\Concept;
use App\Models\Dict\ConceptCategory;
use App\Models\Dict\Dialect;
use App\Models\Dict\Gramset;
use App\Models\Dict\Lang;
use App\Models\Dict\Lemma;
use App\Models\Dict\LemmaFeature;
use App\Models\Dict\Meaning;
use App\Models\Dict\MeaningText;
use App\Models\Dict\PartOfSpeech;
use App\Models\Dict\Relation;
use App\Models\Dict\Wordform;

class LemmaController extends Controller
{
    public $url_args = [];
    public $args_by_get = '';

    /**
     * Instantiate a new new controller instance.
     *
     * @return void
     */
    public function __construct(Request $request)
    {
        // permission= dict.edit, redirect failed users to /dict/lemma/, authorized actions list:
        $this->middleware(
            'auth:dict.add,/dict/lemma/',
            ['only' => ['create', 'store', 'createPhonetic', 'history']]
        );
        $this->middleware(
            'auth:dict.edit,/dict/lemma/',
            ['only' => [
                'edit',
                'update',
                'destroy',
                'editExample',
                'removeExample',
                'editExamples',
                'updateExamples',
                'storeSimple',
                'store',
                'createWordform',
                'updateWordformFromText',
                'editWordforms',
                'updateWordforms',
                'checkWordforms',
                'reloadStemAffixByWordforms',
                'setDialectal'
            ]]
        );

        $this->url_args = Lemma::urlArgs($request);

        $this->args_by_get = search_values_by_URL($this->url_args);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     * 
     */
    public function index()
    {
        $args_by_get = $this->args_by_get;
        $url_args = $this->url_args;

        $lemmas = Lemma::search($url_args);
        //dd(to_sql($lemmas));        
        $numAll = $lemmas->count();

        $lemmas = $lemmas->paginate($url_args['limit_num']);
        //dd($lemmas);        
        $pos_values = [NULL => ''] + PartOfSpeech::getGroupedListWithQuantity('lemmas');

        //$lang_values = Lang::getList();
        $lang_values = [NULL => ''] + Lang::getListWithQuantity('lemmas', !user_dict_edit());
        $gramset_values = Gramset::getList($url_args['search_pos'], $url_args['search_lang'], true);
        $dialect_values = Dialect::getList($url_args['search_lang']);
        $concept_category_values = [NULL => ''] + ConceptCategory::getList();
        $concept_values = [NULL => ''] + Concept::getList(
            $url_args['search_concept_category'], $url_args['search_pos'], true
        );
        $not_changeable_pos_list = PartOfSpeech::notChangeablePOSIdList();

        return view(
            'dict.lemma.index',
            compact(
                'concept_values',
                'concept_category_values',
                'dialect_values',
                'gramset_values',
                'lang_values',
                'lemmas',
                'numAll',
                'not_changeable_pos_list',
                'pos_values',
                'args_by_get',
                'url_args'
            )
        );
    }

    public function simpleSearch(Request $request)
    {
        $args_by_get = $this->args_by_get;
        $url_args = $this->url_args;

        $lemmas = Lemma::simpleSearch($url_args['search_w']);
        $numAll = $lemmas->count();
        $lemmas = $lemmas->orderBy('lemma')->paginate($url_args['limit_num']);

        return view(
            'dict.lemma.search.simple',
            compact('lemmas', 'numAll', 'args_by_get', 'url_args')
        );
    }

    /**
     * Search lemmas by wordforms with grammatical attributes
     * 
     * @return \Illuminate\Http\Response
     */
    public function byWordforms()
    {
        $args_by_get = $this->args_by_get;
        $url_args = $this->url_args;

        $lemmas = Lemma::searchByWordformGrams($url_args);

        $numAll = $lemmas->count();

        $lemmas = $lemmas->paginate($url_args['limit_num']);

        $pos_values = PartOfSpeech::getChangeableListWithQuantity('lemmas');

        $lang_values = Lang::getListWithQuantity('lemmas', true);

        $gramset_values = [NULL => ''] + Gramset::getList($url_args['search_pos'], $url_args['search_lang'], true);
        $dialect_values = $url_args['search_lang'] ? [NULL => ''] + Dialect::getList($url_args['search_lang']) : [];

        return view(
            'dict.lemma.by_wordforms',
            compact(
                'dialect_values',
                'gramset_values',
                'lang_values',
                'lemmas',
                'pos_values',
                'numAll',
                'args_by_get',
                'url_args'
            )
        );
    }

    public function wordformGramForm(Request $request)
    {
        $count = (int)$request->input('count');
        $lang_id = (int)$request->input('lang_id');
        $pos_id = (int)$request->input('pos_id');
        $gramset_values = $pos_id ? [NULL => ''] + Gramset::getList($pos_id, $lang_id, true) : [];

        return view(
            'dict.lemma.search._wordform_gram_form',
            compact('count', 'gramset_values')
        );
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
        $args_by_get = $this->args_by_get;
        $url_args = $this->url_args;

        $phrase_values = (array)$request->input('phrase_lemmas');
        $pos_id = (int)$request->input('pos_id');
        if (!$pos_id) {
            $pos_id = PartOfSpeech::getIDByCode('Noun');
        }

        $lang_id = User::userLangID();
        //        $dialect_id = User::userDialectID();
        $wordform_dialect_value = User::userDialects();
        //var_dump($dialect_value);        
        $new_meaning_n = 1;

        $pos_values = PartOfSpeech::getGroupedList();
        $lang_values = Lang::getList();
        //        $langs_for_meaning = Lang::getListInterface();
        $langs_for_meaning = Lang::getListForMeaning();

        $dialect_values = $lang_id ? Dialect::getList($lang_id) : Dialect::getList(); //['NULL'=>'']+
        $place_values = Place::getListByLang($lang_id);
        //dd($dialect_values);        
        return view(
            'dict.lemma.create',
            compact(
                'wordform_dialect_value',
                'dialect_values',
                'langs_for_meaning',
                'lang_id',
                'lang_values',
                'new_meaning_n',
                'phrase_values',
                'place_values',
                'pos_id',
                'pos_values',
                'args_by_get',
                'url_args'
            )
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //dd($request->all());        
        $this->validate($request, [
            'lemma'  => 'required|max:255',
            'lang_id' => 'required|numeric',
            //            'pos_id' => 'numeric',
        ]);

        $lemma = Lemma::storeLemma($request->all());

        LemmaFeature::store($lemma->id, $request);
        $lemma->storePhrase($request->phrase);
        //        $lemma->storeDialects($request->dialects);

        Meaning::storeLemmaMeanings($request->new_meanings, $lemma->id);

        //        $lemma->updateTextLinks();

        return Redirect::to('/dict/lemma/' . ($lemma->id) . ($this->args_by_get))
            ->withSuccess(trans('messages.created_success'));
    }

    public function createPhonetic($id, Request $request)
    {
        $old_lemma = Lemma::find($id);
        if (!$old_lemma || !$request->new_lemma) {
            return Redirect::to('/dict/lemma/' . ($id) . ($this->args_by_get ? $this->args_by_get . '&' : '?'))
                ->withError("Can't create empty lemma");
        }
        $data = $old_lemma->dataForCopy($request->new_lemma);
        list($new_lemma, $wordforms, $stem, $affix, $gramset_wordforms, $stems)
            = Grammatic::parseLemmaField($data);
        $lemma = Lemma::store($new_lemma, $old_lemma->pos_id, $old_lemma->lang_id);
        $lemma->storeAddition($wordforms, $stem, $affix, $gramset_wordforms, $data, $data['wordform_dialect_id'], $stems);
        Meaning::storeLemmaMeanings($data['new_meanings'], $lemma->id);
        return Redirect::to('/dict/lemma/' . ($lemma->id) . ($this->args_by_get ? $this->args_by_get . '&' : '?') . 'update_text_links=1')
            ->withSuccess(trans('messages.created_success'));
    }

    /**
     * Store a newly created resource in storage.
     * 
     * URL: /dict/lemma/store_simple?lang_id=4&lemma=täh&meaning=test1&pos_id=5
     * 
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function storeSimple(Request $request)
    {
        $this->validate($request, [
            'lemma'  => 'required|max:255',
            'lang_id' => 'required|numeric',
            'pos_id' => 'numeric',
        ]);

        $lemma = Lemma::storeLemma($request->all());
        //dd($request->all());
        LemmaFeature::store($lemma->id, $request);

        for ($i = 0; $i < 2; $i++) {
            $meaning_text = $request->{'meaning' . ($i > 0 ? $i : '')};
            if ($meaning_text) {
                $new_meanings[$i] = [
                    'meaning_n' => $i + 1,
                    'meaning_text' =>
                    [Lang::getIDByCode('ru') => $meaning_text]
                ];
            }
        }
        Meaning::storeLemmaMeanings($new_meanings, $lemma->id);
        $lemma->updateTextLinks();

        /*        if ($request->label_id) {
            $label_id = $request->label_id;
            $lemma->labels()->attach([$label_id]);
            foreach ($lemma->meanings as $meaning) {
                $meaning->labels()->attach([$label_id]);
            }
            if ($label_id == Label::ZaikovLabel) {
                return view('service.dict.zaikov._row', 
                        compact('label_id', 'lemma'));
            }
        }*/

        return $lemma->id;
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id, Request $request)
    {
        $lemma = Lemma::with([
            'meanings.collocations.collocateMeaning.lemma',
            'meanings.collocations.conceptCategory',
        ])->find($id);
        if (!$lemma)
            return Redirect::to('/dict/lemma/' . ($this->args_by_get))
                ->withErrors('error.no_lemma');

        $update_text_links = (int)$request->update_text_links;

        $langs_for_meaning = Lang::getListWithPriority($lemma->lang_id);
        $meanings = $lemma->meanings;
        $example_previews = [];
        $preview_builder = new MeaningExamplePreview();

        foreach ($meanings as $meaning) {
            $meaning->setRelation('lemma', $lemma);

            $example_previews[$meaning->id] =
                $preview_builder->forMeaning(
                    $meaning,
                    0,
                    (bool) $update_text_links
                );
        }
        $meaning_texts = $lemma->getMeaningTexts();
        $meaning_relations = $lemma->getMeaningRelations();
        $translation_values = $lemma->getMeaningTranslations();

        $dialect_values = Dialect::getList($lemma->lang_id);
        $phrases = $lemma->phrases->sortBy('lemma');
        $args_by_get = $this->args_by_get;
        $url_args = $this->url_args;

        $user = User::currentUser();
        $informant_id = $user ? $user->informant_id : NULL;

        return view(
            'dict.lemma.show',
            compact(
                'dialect_values',
                'example_previews',
                'informant_id',
                'lemma',
                'meaning_texts',
                'meaning_relations',
                'phrases',
                'translation_values',
                'update_text_links',
                'args_by_get',
                'url_args'
            )
        );
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $args_by_get = $this->args_by_get;
        $url_args = $this->url_args;
        $lemma = Lemma::findOrFail((int)$id);
        if (!$lemma) {
            return Redirect::to('/dict/lemma/' . ($this->args_by_get))
                ->withErrors('error.no_lemma');
        }
        $pos_values = ['NULL' => ''] + PartOfSpeech::getGroupedList();
        $lang_values = Lang::getList();
        //        $gramset_values = ['NULL'=>'']+Gramset::getList($lemma->pos_id,$lemma->lang_id,true);
        $langs_for_meaning = Lang::getListWithPriority($lemma->lang_id);
        $new_meaning_n = $lemma->getNewMeaningN();
        $relation_values = Relation::getList();

        $all_meanings = [];
        $lemmas = Lemma::with(['meanings.meaningTexts.lang'])
            ->where('lang_id', $lemma->lang_id)
            ->where('pos_id', $lemma->pos_id)
            ->where('id', '<>', $lemma->id)
            ->orderBy('lemma')->get();

        foreach ($lemmas as $lem) {
            $hasMultipleMeanings = $lem->meanings->count() > 1;

            foreach ($lem->meanings as $meaning) {
                $texts = [];

                foreach ($meaning->meaningTexts as $meaningText) {
                    if (!$meaningText->meaning_text) {
                        continue;
                    }

                    $text = $meaningText->meaning_text;

                    if ($meaningText->lang && $meaningText->lang->code) {
                        $text = $meaningText->lang->code . ': ' . $text;
                    }

                    $texts[] = $text;
                }

                $meaningText = implode(', ', $texts);

                if ($hasMultipleMeanings) {
                    $meaningText = $meaning->meaning_n . ') ' . $meaningText;
                }

                $all_meanings[$meaning->id] = $lem->lemma . ' (' . $meaningText . ')';
            }
        }

        $relation_meanings =
            $meaning_relation_values =
            $translation_values = [];

        foreach ($lemma->meanings as $meaning) {
            foreach ($meaning->meaningRelations as $meaning_relation) {
                $relation_id = $meaning_relation->pivot->relation_id;
                $meaning2_id = $meaning_relation->pivot->meaning2_id;
                $relation_meanings[$meaning->id][$relation_id][] = $meaning2_id;
                if (isset($all_meanings[$meaning2_id])) {
                    $meaning_relation_values[$meaning2_id] = $all_meanings[$meaning2_id];
                }
            }

            foreach (array_keys($langs_for_meaning) as $l_id) {
                $translation_values[$meaning->id][$l_id] = [];
                $meaning_translations = $meaning->translations()->wherePivot('lang_id', $l_id)->get();
                if ($meaning_translations) {
                    foreach ($meaning_translations as $meaning_translation) {
                        $meaning2_id = $meaning_translation->pivot->meaning2_id;
                        $meaning2_obj = Meaning::find($meaning2_id);
                        if ($meaning2_obj) {
                            $translation_values[$meaning->id][$l_id][$meaning2_id]
                                = $meaning2_obj->getLemmaMultilangMeaningTextsString();
                        }
                    }
                }
            }
        }

        $all_meanings = $meaning_relation_values;
        $phrase_values = $lemma->phraseLemmas->pluck('lemma', 'id')->toArray();
        $wordform_dialect_value = $lemma->wordformDialectPrefer();
        //dd($wordform_dialect_value);
        $lemma_variants = $lemma->variants->pluck('lemma', 'id')->toArray();
        $dialect_values = Dialect::getList($lemma->lang_id);
        $dialects_value = !$lemma->dialects ? []
            : $lemma->dialects->pluck('id')->toArray();
        $concept_values = Concept::getList(NULL, $lemma->pos_id != PartOfSpeech::getIDByCode('PHRASE') ? $lemma->pos_id : NULL); //[NULL=>'']+
        $place_values = Place::getListByLang($lemma->lang_id);

        return view(
            'dict.lemma.edit',
            compact(
                'all_meanings',
                'concept_values',
                'lang_values',
                'wordform_dialect_value',
                'dialect_values',
                'langs_for_meaning',
                'lemma',
                'lemma_variants',
                'new_meaning_n',
                'dialects_value',
                'phrase_values',
                'pos_values',
                'relation_values',
                'relation_meanings',
                'translation_values',
                'place_values',
                'args_by_get',
                'url_args'
            )
        );
    }

    /**
     * Shows the form for editing of lemma's text examples.
     *
     * @param  int  $id - ID of lemma
     * @return \Illuminate\Http\Response
     */
    public function editExamples(Request $request, $id)
    {
        $lemma = Lemma::find($id);

        if (!$lemma) {
            return Redirect::to('/dict/lemma/' . ($this->args_by_get))
                ->withErrors('error.no_lemma');
        }

        $langs_for_meaning = Lang::getListWithPriority($lemma->lang_id);
        $meanings = $lemma->meanings;
        $meaning_texts = [];

        foreach ($meanings as $meaning) {
            foreach ($langs_for_meaning as $lang_id => $lang_text) {
                $meaning_text_obj = MeaningText::where('lang_id', $lang_id)->where('meaning_id', $meaning->id)->first();

                if ($meaning_text_obj) {
                    $meaning_texts[$meaning->id][$lang_text] = $meaning_text_obj->meaning_text;
                }
            }
        }

        $show_checked = $request->get('show_checked') == 1;

        /*
        * Принимаем только грамсеты, доступные среди примеров текущей леммы.
        * Это не позволяет отфильтровать страницу чужими или несуществующими ID.
        */
        $example_gramset_values = $lemma->exampleGramsetValues();

        $search_example_gramsets = array_values(array_filter(array_map('intval', (array)$request->get('search_example_gramsets', []))));
        $search_example_gramsets = array_values(array_intersect($search_example_gramsets, array_map('intval', array_keys($example_gramset_values))));

        $per_page = 25;

        $current_page = LengthAwarePaginator::resolveCurrentPage();

        $sentences_page = $lemma->sentencesPage($current_page, $per_page, $show_checked, $search_example_gramsets);

        $sentences = new LengthAwarePaginator($sentences_page['sentences'], $sentences_page['total'], $per_page, $sentences_page['current_page']);
        $sentences->setPath($request->url());
        $sentences->appends($request->except('page'));

        $filter_url_args = is_array($this->url_args) ? $this->url_args : [];

        unset($filter_url_args['show_checked']);
        unset($filter_url_args['page']);
        unset($filter_url_args['search_example_gramsets']);

        return view('dict.lemma.edit_examples')
            ->with([
                'back_to_url'    => '/dict/lemma/' . $lemma->id,
                'filter_url_args' => $filter_url_args,
                'example_gramset_values' => $example_gramset_values,
                'lemma'          => $lemma,
                'meanings'       => $lemma->meanings,
                'meaning_texts'  => $meaning_texts,
                'search_example_gramsets' => $search_example_gramsets,
                'sentences'      => $sentences,
                'show_checked' => $show_checked,
                'total_count' => $sentences_page['total_count'],
                'args_by_get'    => $this->args_by_get,
                'url_args'       => $this->url_args,
            ]);
    }

    /**
     * Shows the form for editing of text example for all lemma meanings connected with this sentence.
     *
     * @param  int  $id - ID of lemma
     * @param  int  $example_id - ID of example
     * @return \Illuminate\Http\Response
     */
    public function editExample(Request $request, $id, $example_id)
    {
        $lemma = Lemma::find($id);
        if (!$lemma) {
            return Redirect::to('/dict/lemma/' . ($this->args_by_get))
                ->withErrors('error.no_lemma');
        }

        $example_return = $this->exampleReturnData(
            $request,
            $lemma->id
        );

        list($sentence, $meanings, $meaning_texts, $w_id) =
            MeaningTextRel::preparationForExampleEdit($example_id);

        if ($sentence == NULL) {
            return Redirect::to('/dict/lemma/' . ($lemma->id) . ($this->args_by_get))
                ->withError(trans('messages.invalid_id'));
        }

        $translations = SentenceTranslation::whereSentenceId($sentence['sent_obj']->id)
            ->whereWId($sentence['w_id'])->get();
        $fragment = SentenceFragment::getBySW($sentence['sent_obj']->id, $w_id);

        $back_to_url = '/dict/lemma/' . $lemma->id;
        $route = array('lemma.update.examples', $id);

        $langs_for_meaning = Lang::getListForMeaning();
        foreach ($translations as $translation) {
            unset($langs_for_meaning[$translation->lang_id]);
        }

        $args_by_get = $this->args_by_get;
        $url_args = $this->url_args;

        return view(
            'dict.lemma.example.edit',
            compact(
                'back_to_url',
                'example_return',
                'fragment',
                'id',
                'langs_for_meaning',
                'lemma',
                'meaning_texts',
                'meanings',
                'route',
                'sentence',
                'translations',
                'args_by_get',
                'url_args'
            )
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        // https://laravel.com/api/5.1/Illuminate/Database/Eloquent/Model.html#method_touch
        $lemma = Lemma::find($id);
        if (!$lemma) {
            return Redirect::to('/dict/lemma/' . ($this->args_by_get))
                ->withErrors('error.no_lemma');
        }

        $this->validate($request, [
            'lemma'  => 'required|max:255',
            'lang_id' => 'required|numeric',
            //            'pos_id' => 'numeric',
        ]);

        return DB::transaction(function () use ($request, $id, $lemma) {
            $before = $lemma->textWordformPairKeys();

            // false: не запускаем старый updateTextWordformLinks() внутри LemmaModify::storeAddition().
            $lemma->updateLemma($request->all(), false);

            // MEANINGS UPDATING
            Meaning::updateLemmaMeanings($request->ex_meanings); // existing meanings
            Meaning::storeLemmaMeanings($request->new_meanings, $id);  // new meanings, i.e. meanings created by user in form now

            // Вместо старого пересчёта text_wordform в storeAddition()
            // синхронизируем затронутые пары после обновления леммы и значений.
            $after = $lemma->textWordformPairKeys();

            foreach ($before + $after as $pair) {
                Wordform::reconcileTextWordformLinksForPair(
                    $pair[0],
                    $pair[1]
                );
            }

            return Redirect::to(
                '/dict/lemma/' . $lemma->id
                    . ($this->args_by_get ? $this->args_by_get . '&' : '?')
                    . 'update_text_links=1'
            )->withSuccess(trans('messages.updated_success'));
        });
    }

    /**
     * /dict/lemma/remove/example/5177_1511_1_8
     * 
     * @param type $example_id
     * @return int
     */
    public function removeExample($example_id)
    {
        if (preg_match("/^(\d+)\_(\d+)_(\d+)_(\d+)$/", (string)$example_id, $regs)) {
            DB::statement('UPDATE meaning_text SET relevance=0' .
                ' WHERE meaning_id=' . (int)$regs[1] .
                ' AND text_id=' . (int)$regs[2] .
                ' AND s_id=' . (int)$regs[3] .
                ' AND w_id=' . (int)$regs[4]);
            return 1;
        }
        return 0;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function updateExamples(Request $request, $id)
    {
        $example_return = $this->exampleReturnData($request, $id);

        try {
            MeaningTextRel::updateExamples(
                (array) $request->input('relevance', [])
            );
        } catch (\InvalidArgumentException $exception) {
            return Redirect::back()
                ->withErrors(['relevance' => $exception->getMessage()])
                ->withInput();
        }

        if ($example_return && $request->get('after_save') !== 'continue') {
            return Redirect::to($example_return['url'])
                ->withSuccess(trans('messages.updated_success'));
        }

        if ($request->get('after_save') == 'continue') {
            $url = LaravelLocalization::localizeURL('/dict/lemma/' . $id . '/edit/examples');
        } else {
            $url = $request['back_to_url'];
        }

        return Redirect::to($url . $this->args_by_get)
            ->withSuccess(trans('messages.updated_success'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $error = false;
        //        $status_code = 200;
        $result = [];
        if ($id != "" && $id > 0) {
            try {
                $lemma = Lemma::find($id);
                if ($lemma) {
                    $result['message'] = trans('dict.lemma_removed', ['name' => $lemma->lemma]);
                    $lemma->remove();
                } else {
                    $error = true;
                    $result['error_message'] = trans('messages.record_not_exists');
                }
            } catch (\Exception $ex) {
                $error = true;
                //                    $status_code = $ex->getCode();
                $result['error_code'] = $ex->getCode();
                $result['error_message'] = $ex->getMessage();
            }
        } else {
            $error = true;
            //            $status_code = 400;
            $result['message'] = 'Request data is empty';
        }

        if ($error) {
            return Redirect::to('/dict/lemma/' . ($this->args_by_get))
                ->withErrors($result['error_message']);
        }
        return Redirect::to('/dict/lemma/' . ($this->args_by_get))
            ->withSuccess($result['message']);
    }

    /**
     * Shows history of lemma.
     *
     * @param  int  $id - ID of lemma
     * @return \Illuminate\Http\Response
     */
    public function history($id)
    {
        $lemma = Lemma::find($id);
        if (!$lemma) {
            return Redirect::to('/dict/lemma/' . ($this->args_by_get))
                ->withErrors('error.no_lemma');
        }
        //dd($lemma->revisionHistory);        
        return view('dict.lemma.history')
            ->with([
                'lemma' => $lemma,
                'args_by_get'    => $this->args_by_get,
                'url_args'       => $this->url_args,
            ]);
    }

    /** Gets list of longest lemmas, 
     * gets first N lemmas sorted by length.
     *  
     */
    public function sortedByLength()
    {
        $builder = Lemma::select(DB::raw('*, char_length(lemma) as char_length'))
            ->whereRaw('char_length(lemma) >10');

        $numAll = $builder->count();

        $lemmas = $builder->latest('char_length')
            ->paginate($this->url_args['limit_num']);

        return view('dict.lemma.sorted_by_length')
            ->with(
                array(
                    'lemmas'      => $lemmas,
                    'numAll'      => $numAll,
                    'args_by_get' => $this->args_by_get,
                    'url_args'    => $this->url_args,
                )
            );
    }


    /** Gets list of all semantic relations, 
     *  
     */
    public function relation()
    {
        $lemmas = Lemma::select(DB::raw('lemmas.id as lemma1_id, lemmas.lemma as lemma1, relation_id, meaning1_id, meaning2_id'))
            ->join('meanings', 'lemmas.id', '=', 'meanings.lemma_id')
            ->join('meaning_relation', 'meanings.id', '=', 'meaning_relation.meaning1_id');

        if ($this->url_args['search_lemma']) {
            $lemmas = $lemmas->where('lemma', 'like', $this->url_args['search_lemma']);
        }

        foreach (['lang', 'pos', 'relation'] as $var) {
            if ($this->url_args['search_' . $var]) {
                $lemmas = $lemmas->where($var . '_id', $this->url_args['search_' . $var]);
            }
        }

        $numAll = $lemmas->count();
        $lemmas = $lemmas->orderBy('lemma')->paginate($this->url_args['limit_num']);

        $pos_values = PartOfSpeech::getList(); //getGroupedListWithQuantity('lemmas');

        $lang_values = Lang::getList(); //getListWithQuantity('lemmas');

        $relation_values = Relation::getList(); //getListWithQuantity('lemmas');

        return view('dict.lemma.relation')
            ->with(
                [
                    'lemmas'          => $lemmas,
                    'lang_values'     => $lang_values,
                    'numAll'          => $numAll,
                    'pos_values'      => $pos_values,
                    'relation_values' => $relation_values,
                    'args_by_get'     => $this->args_by_get,
                    'url_args'        => $this->url_args,
                ]
            );
    }

    public function omonyms(Request $request)
    {
        $lemmas = Lemma::groupBy('lemma', 'pos_id', 'lang_id')
            ->havingRaw('count(*) > 1');

        if ($this->url_args['search_lemma']) {
            $lemmas = $lemmas->where('lemma', 'like', $this->url_args['search_lemma']);
        }

        foreach (['lang', 'pos'] as $var) {
            if ($this->url_args['search_' . $var]) {
                $lemmas = $lemmas->where($var . '_id', $this->url_args['search_' . $var]);
            }
        }

        $ids = [];
        foreach ($lemmas->get() as $lemma) {
            $omonyms = Lemma::where('lemma', 'like', $lemma->lemma)
                ->where('lang_id', $lemma->lang_id)
                ->where('pos_id', $lemma->pos_id)->get(['id']);
            foreach ($omonyms as $omonym) {
                $ids[] = $omonym->id;
            }
        }

        $lemmas = Lemma::whereIn('id', $ids);
        $numAll = $lemmas->count();
        $lemmas = $lemmas->orderBy('lemma')->paginate($this->url_args['limit_num']);

        $pos_values = PartOfSpeech::getList();
        $lang_values = Lang::getList();

        return view('dict.lemma.omonyms')
            ->with(
                [
                    'lemmas'          => $lemmas,
                    'lang_values'     => $lang_values,
                    'numAll'          => $numAll,
                    'pos_values'      => $pos_values,
                    'args_by_get'     => $this->args_by_get,
                    'url_args'        => $this->url_args,
                ]
            );
    }

    public function fullNewList(Request $request)
    {
        $portion = 1000;
        $lemmas = Lemma::lastCreated($portion)
            ->groupBy(function ($item, $key) {
                return (string)$item['created_at']->formatLocalized(trans('main.date_format'));
            });
        if (!$lemmas) {
            return Redirect::to('/');
        }
        return view('dict.lemma.list.full_new')
            ->with(['new_lemmas' => $lemmas]);
    }

    /**
     * /dict/lemma/limited_new_list
     * @param Request $request
     * @return Response
     */
    public function limitedNewList(Request $request)
    {
        $limit = (int)$request->input('limit');
        $lemmas = Lemma::lastCreated($limit);
        if ($lemmas) {
            return view('dict.lemma.list.limited_new')
                ->with(['new_lemmas' => $lemmas]);
        }
    }

    public function fullUpdatedList(Request $request)
    {
        $portion = 100;
        $lemmas = Lemma::lastUpdated($portion, 1);
        if (!$lemmas) {
            return Redirect::to('/');
        }
        return view('dict.lemma.list.full_updated')
            ->with(['last_updated_lemmas' => $lemmas]);
    }

    /**
     * /dict/lemma/limited_updated_list
     * @param Request $request
     * @return Response
     */
    public function limitedUpdatedList(Request $request)
    {
        $limit = (int)$request->input('limit');
        $lemmas = Lemma::lastUpdated($limit);
        //dd($lemmas);                                
        if ($lemmas) {
            return view('dict.lemma.list.limited_updated')
                ->with(['last_updated_lemmas' => $lemmas]);
        }
    }


    /**
     * Display a page with list of phrases and lemmas which constitutes these lemmas.
     */
    public function phrases()
    {
        $lemmas = Lemma::where('pos_id', PartOfSpeech::getPhraseID())->orderBy('lemma');

        if ($this->url_args['search_lemma']) {
            $lemmas = $lemmas->where('lemma', 'like', $this->url_args['search_lemma']);
        }

        if ($this->url_args['search_lang']) {
            $lemmas = $lemmas->where('lang_id', $this->url_args['search_lang']);
        }

        if ($this->url_args['search_meaning']) {
            $search_meaning = $this->url_args['search_meaning'];
            $lemmas = $lemmas->whereIn('id', function ($query) use ($search_meaning) {
                $query->select('lemma_id')
                    ->from('meanings')
                    ->whereIn('id', function ($query) use ($search_meaning) {
                        $query->select('meaning_id')
                            ->from('meaning_texts')
                            ->where('meaning_text', 'like', $search_meaning);
                    });
            });
        }


        $lemmas = $lemmas->groupBy('lemmas.id')
            ->with(['meanings' => function ($query) {
                $query->orderBy('meaning_n');
            }]);
        $numAll = $lemmas->get()->count();
        $lemmas = $lemmas->paginate($this->url_args['limit_num']);

        $pos_values = PartOfSpeech::getGroupedListWithQuantity('lemmas');
        $lang_values = Lang::getListWithQuantity('lemmas');

        return view('dict.lemma.phrases')
            ->with(
                array(
                    'lang_values'    => $lang_values,
                    'lemmas'         => $lemmas,
                    'numAll'         => $numAll,
                    'args_by_get'    => $this->args_by_get,
                    'url_args'       => $this->url_args,
                )
            );
    }

    /**
     * Заново выделить неизменяемую часть по существующим словоформам
     * и обновить аффиксы у словоформ
     * Re-highlight the unchangeble part by existing word forms
     * and update affixes of wordforms
     * 
     * @param Int $id
     * @return string
     */
    function reloadStemAffixByWordforms($id)
    {
        $lemma = Lemma::find($id);
        if (!$lemma) {
            return Redirect::to('/dict/lemma/' . ($this->args_by_get))
                ->withErrors('error.no_lemma');
        }

        $lemma->reloadStemAffixByWordforms();

        $lemma->updateWordformAffixes(true);

        return $lemma->dictForm();
    }

    /**
     * SQL: select lemmas.id as lem_id, lemma, count(*) as frequency from lemmas, meaning_text, meanings where meaning_text.meaning_id=meanings.id and meanings.lemma_id=lemmas.id and relevance>0 group by lem_id order by frequency DESC;
     * select lemma_id, count(*) as frequency from meaning_text
     * @param Request $request
     * @return \Illuminate\Http\Response
     */
    public function frequencyInTexts(Request $request)
    {
        $args_by_get = $this->args_by_get;
        $url_args = $this->url_args;
        $locale = LaravelLocalization::getCurrentLocale();

        $lemmas_for_lang = Lemma::selectFromMeaningText()
            ->groupBy('lang_id')
            ->latest('frequency')
            ->get(['lang_id', DB::raw('count(*) as frequency')]);
        $lang_values = [];
        foreach ($lemmas_for_lang as $lemma) {
            $lang_values[$lemma->lang_id] = $lemma->lang->name . " (" . number_format($lemma->frequency, 0, '', ' ') . ")";
        }
        //dd($lemmas_for_lang);
        $lemmas_for_pos = Lemma::selectFromMeaningText()
            ->whereNotNull('pos_id')
            ->groupBy('pos_id')
            ->latest('frequency')
            ->get(['pos_id', DB::raw('count(*) as frequency')]);
        //dd($lemmas_for_pos);        
        $pos_values = [NULL => ''];
        foreach ($lemmas_for_pos as $lemma) {
            $pos_values[$lemma->pos_id] = $lemma->pos->name . " (" . number_format($lemma->frequency, 0, '', ' ') . ")";
        }

        if ($url_args['search_lang']) {
            $lemmas = Lemma::whereIn('id', function ($q1) use ($url_args) {
                $q1->select('lemma_id')->from('meanings')
                    ->whereIn('id', function ($q2) use ($url_args) {
                        $q2->select('meaning_id')->from('meaning_text')
                            ->where('relevance', '>', 0);
                        if ($url_args['search_dialect']) {
                            $q2->whereIn('text_id', function ($q) use ($url_args) {
                                $q->select('text_id')->from('dialect_text')
                                    ->whereDialectId($url_args['search_dialect']);
                            });
                        }
                    });
            })->whereLangId($url_args['search_lang']);

            /*            $lemmas = Lemma::selectFromMeaningText($url_args['search_dialect'])
                           ->join('parts_of_speech','parts_of_speech.id','=','lemmas.pos_id')
                           ->whereLangId($url_args['search_lang'])
                           ->groupBy('lemma_id', 'word_id')
                           ->latest('lemma');
*/
            if ($url_args['search_pos']) {
                $lemmas = $lemmas->wherePosId($url_args['search_pos']);
            }
            //dd(to_sql($lemmas));
            //            $lemma_coll = $lemmas->get(['lemma', 'lemma_id', 'parts_of_speech.name_'.$locale.' as pos_name']);
            $lemma_coll = $lemmas->with('meanings')->with('pos')->orderBy('lemma')->get(['lemma', 'id', 'pos_id']);
            //dd($lemma_coll);            
            $lemmas = [];
            foreach ($lemma_coll as $lemma) {
                //dd($lemma);                
                /*                if (isset($lemmas[$lemma->lemma_id])) {
                    $lemmas[$lemma->lemma_id]['frequency'] = 1+$lemmas[$lemma->lemma_id]['frequency'];
                    continue;
                }
                $lemmas[$lemma->lemma_id] = [
                    'lemma'=>$lemma->lemma, 
                    'pos_name'=>$lemma->pos_name, 
                    'frequency'=>1];*/
                $frequence = DB::table('meaning_text')->whereIn('meaning_id', function ($q) use ($lemma) {
                    $q->select('id')->from('meanings')->whereLemmaId($lemma->id);
                })->where('relevance', '>', 0)->count();
                /*                $lemmas[$lemma->id] = [
                    'lemma'=>$lemma->lemma, 
                    'pos_name'=>$lemma->pos ? $lemma->pos->name : null, 
                    'frequency'=>$frequence];*/
                $lemmas[$lemma->id] = [
                    'lemma' => $lemma->lemma,
                    'pos_name' => $lemma->pos ? $lemma->pos->name : null,
                    'frequency' => $frequence
                ];
            }
        } else {
            $lemmas = NULL;
        }
        $dialect_values = [NULL => ''] + Dialect::getList();
        //dd($lemmas);                
        return view(
            'corpus.text.frequency.lemmas',
            compact(
                'dialect_values',
                'lang_values',
                'lemmas',
                'pos_values',
                'args_by_get',
                'url_args'
            )
        );
    }

    public function getWordformTotal($id)
    {
        $lemma = Lemma::findOrFail((int)$id);
        $lemma->updateWordformTotal();
        return "(" . $lemma->wordform_total . ")";
    }

    public function setStatus(int $id, int $label_id, int $status)
    {
        DB::statement("UPDATE label_lemma set status='$status' where"
            . " lemma_id='$id' and label_id='$label_id'");
        return Lemma::findOrFail($id)->labelStatus($label_id);
    }

    public function removeLabel(int $id, int $label_id)
    {
        $lemma = Lemma::find($id);
        if (!$lemma) {
            return;
        }

        foreach ($lemma->meanings as $meaning) {
            $meaning->labels()->detach($label_id);
        }
        $lemma->labels()->detach($label_id);
    }

    public function addLabel(int $id, int $label_id)
    {
        $lemma = Lemma::find($id);
        //        DB::statement("INSERT INTO label_lemma (lemma_id, label_id, status)"
        //                    . " VALUES ('$id', '$label_id', 0)");
        if ($lemma) {
            $lemma->labels()->syncWithoutDetaching([$label_id]);
            foreach ($lemma->meanings as $meaning) {
                $meaning->labels()->syncWithoutDetaching([$label_id]);
            }
        }
        return;
    }

    public function setDialectal(int $id, Request $request)
    {
        $is_norm = $request->is_norm;

        $lemma = Lemma::find($id);
        if ($lemma) {
            $lemma->is_norm = $is_norm ? 1 : 0;
            $lemma->save();
        }
    }

    /**
     * Проверяет внутренний адрес возврата к примерам этой леммы.
     */
    protected function exampleReturnData(Request $request, $lemma_id)
    {
        $return_path = $request->input('examples_return');

        if ($return_path === null || $return_path === '') {
            return null;
        }

        $this->validate($request, [
            'examples_return' => 'required|string|max:4096',
        ]);

        $parts = parse_url($return_path);

        if (
            $parts === false
            || isset($parts['scheme'])
            || isset($parts['host'])
            || !preg_match('~^/dict/meaning/([1-9][0-9]*)/examples/search$~D', $parts['path'] ?? '', $matches)
        ) {
            abort(422);
        }

        $meaning_id = (int) $matches[1];

        Meaning::where('id', $meaning_id)
            ->where('lemma_id', $lemma_id)
            ->firstOrFail();

        $query = [];
        parse_str($parts['query'] ?? '', $query);

        $query = array_intersect_key($query, array_flip([
            'distance_from',
            'distance_to',
            'only_checked',
            'open_original',
            'page',
            'partner_meaning_id',
            'per_page',
            'same_gramset',
            'synset_id',
            'whole_sentence',
            'source_only_checked',
            'source_gramset_ids',
            'corpus_ids',
        ]));

        $query = \App\Library\MeaningExampleFilterInput::returnQuery($query);

        if ($query === null) {
            abort(422);
        }

        $fragment = $parts['fragment'] ?? '';

        if (
            $fragment !== ''
            && !preg_match(
                '~^sentence-' . $meaning_id . '_[0-9]+_[0-9]+_[0-9]+$~D',
                $fragment
            )
        ) {
            abort(422);
        }

        $path = '/dict/meaning/' . $meaning_id . '/examples/search';

        $suffix = $query ? '?' . http_build_query($query) : '';
        $suffix .= $fragment !== '' ? '#' . $fragment : '';

        return [
            'path' => $path . $suffix,
            'url' => LaravelLocalization::localizeURL($path) . $suffix,
        ];
    }
}
