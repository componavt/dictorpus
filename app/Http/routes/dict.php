<?php

use Illuminate\Support\Facades\Route;

Route::group(
    [
        'prefix' => 'dict/',
    ],
    function () {
        //        Route::post('audio/list/{informant_id}/add', 'Dict\AudioController@addLemmasToList')->name('dict.audio.addToList');
        Route::get('audio/list/{informant_id}/add', 'Dict\AudioInformantController@addLemmasToList')->name('dict.audio.addToList');
        Route::get('audio/list/{informant_id}/choose', 'Dict\AudioInformantController@chooseLemmasForList');
        Route::get('audio/list/{informant_id}/delete/{lemma_id}', 'Dict\AudioInformantController@deleteLemmaFromList');
        Route::get('audio/list/{informant_id}/record', 'Dict\AudioInformantController@recordList');
        Route::get('audio/list/{informant_id}/remove', 'Dict\AudioInformantController@removeFromList');
        Route::get('audio/list/{informant_id}/voiced', 'Dict\AudioInformantController@voicedList')->name('informant.audio.voiced');
        Route::get('audio/list/{informant_id}', 'Dict\AudioInformantController@index');
        Route::delete('audio/list/{informant_id}/{id}', 'Dict\AudioInformantController@destroy')->name('informant.audio.destroy');

        Route::post('audio/upload', 'Dict\AudioController@upload');

        Route::get('concept/list', 'Dict\ConceptController@conceptList');
        Route::get('concept/{id}/photo_preview', 'Dict\ConceptController@photoPreview');
        //        Route::get('concept/{id}/photo_view', 'Dict\ConceptController@photoView');
        Route::get('concept/sosd/', 'Dict\ConceptController@SOSD');

        Route::post('concept_category/{id}/move', ['as' => 'concept_category.move', 'uses' => 'Dict\ConceptCategoryController@move']);

        Route::get('dialect/list', 'Dict\DialectController@dialectList');
        Route::get('dialect/{id}/text_count', 'Dict\DialectController@textCount');
        Route::get('dialect/{id}/wordform_count', 'Dict\DialectController@wordformCount');

        Route::get('example/create/{meaning_id}', 'Dict\ExampleController@create');
        Route::get('example/store/{meaning_id}', 'Dict\ExampleController@store');
        Route::get('example/{example_id}/edit', 'Dict\ExampleController@edit');
        Route::get('example/{example_id}/update', 'Dict\ExampleController@update');

        Route::get('gramset/list', 'Dict\GramsetController@gramsetList');
        Route::get('gramset/{id}/lemma_count/{lang_id}/{pos_id}', 'Dict\GramsetController@lemmaCount');
        Route::get('gramset/{id}/text_word_count/{lang_id}/{pos_id}', 'Dict\GramsetController@textWordCount');
        Route::get('gramset/{id}/wordform_count/{lang_id}/{pos_id}', 'Dict\GramsetController@wordformCount');

        Route::get('lemma/{id}/edit/examples', 'Dict\LemmaController@editExamples');
        Route::get('lemma/{id}/edit/example/{example_id}', 'Dict\LemmaController@editExample');
        Route::get('lemma/{id}/history', 'Dict\LemmaController@history');
        Route::get('lemma/{id}/create_phonetic', 'Dict\LemmaController@createPhonetic')->name('lemma.create_phonetic');
        Route::get('lemma/{id}/reload_stem_affix_by_wordforms', 'Dict\LemmaController@reloadStemAffixByWordforms');
        Route::get('lemma/{id}/{label_id}/add_label', 'Dict\LemmaController@addLabel');
        Route::get('lemma/{id}/{label_id}/remove_label', 'Dict\LemmaController@removeLabel');
        Route::get('lemma/{id}/{label_id}/set_status/{status}', 'Dict\LemmaController@setStatus');
        Route::get('lemma/{id}/set_dialectal', 'Dict\LemmaController@setDialectal');
        Route::get('lemma/{id}/wordform_total', 'Dict\LemmaController@getWordformTotal');
        Route::post('lemma/{id}/update/examples', 'Dict\LemmaController@updateExamples')
            ->name('lemma.update.examples');

        Route::get('lemma/by_wordforms', 'Dict\LemmaController@byWordforms')->name('lemma.by_wordforms');
        Route::get('lemma/store_simple', 'Dict\LemmaController@storeSimple');
        Route::get('lemma/list', 'Dict\LemmaApiController@lemmaLangList');
        Route::get('lemma/meanings_list', 'Dict\LemmaApiController@meaningsList');
        Route::get('lemma/list_with_pos_meaning', 'Dict\LemmaApiController@listWithPosMeaning');
        Route::get('lemma/relation', 'Dict\LemmaController@relation');
        Route::get('lemma/remove/example/{example_id}', 'Dict\LemmaController@removeExample');
        Route::get('lemma/omonyms', 'Dict\LemmaController@omonyms');
        Route::get('lemma/phrases', 'Dict\LemmaController@phrases');
        Route::get('lemma/sorted_by_length', 'Dict\LemmaController@sortedByLength')->name('lemma.sorted_by_length');
        Route::get('lemma/suggest_templates', 'Dict\LemmaApiController@suggestTemplates');
        Route::get('lemma/full_new_list', 'Dict\LemmaController@fullNewList');
        Route::get('lemma/full_updated_list', 'Dict\LemmaController@fullUpdatedList');
        Route::get('lemma/limited_new_list', 'Dict\LemmaController@limitedNewList');
        Route::get('lemma/limited_updated_list', 'Dict\LemmaController@limitedUpdatedList');
        Route::get('lemma/simple_search', 'Dict\LemmaController@simpleSearch')->name('lemma.simple_search');
        Route::get('lemma/wordform_gram_form', 'Dict\LemmaController@wordformGramForm');

        Route::put('lemma_wordform/{id}', 'Dict\LemmaWordformController@update')
            ->name('lemma_wordform.update');
        Route::get('lemma_wordform/{id}/edit/', 'Dict\LemmaWordformController@edit');
        Route::get('lemma_wordform/store', 'Dict\LemmaWordformController@store');
        Route::put('lemma_wordform/{id}/destroy', 'Dict\LemmaWordformController@update')
            ->name('lemma_wordform.destroy');
        Route::get('lemma_wordform/{id}/get_bases', 'Dict\LemmaWordformController@getBases');
        Route::get('lemma_wordform/{id}/load/', 'Dict\LemmaWordformController@load');
        Route::get('lemma_wordform/{id}_{dialect_id}/delete_wordforms', 'Dict\LemmaWordformController@deleteWordforms');
        Route::get('lemma_wordform/{id}_{dialect_id}/get_wordforms', 'Dict\LemmaWordformController@getWordforms');
        Route::get('lemma_wordform/{id}_{dialect_id}/reload/', 'Dict\LemmaWordformController@reload');

        Route::get('lemma_wordform/affix_freq', 'Dict\LemmaWordformController@affixFrequency');
        Route::get('lemma_wordform/pos_common_wordforms', 'Dict\LemmaWordformController@posCommonWordforms');

        Route::get('meaning/create', 'Dict\MeaningController@create');
        Route::get('meaning/down/{id}', 'Dict\MeaningController@down');
        Route::get('meaning/example/add/{example_id}/{relevance}', 'Dict\MeaningController@addExample');
        //        Route::get('meaning/examples/reload/{id}', 'Dict\MeaningController@reloadExamples');
        Route::get('meaning/examples/load/{id}', 'Dict\MeaningController@loadExamples');
        Route::get('meaning/examples/load_more/{id}', 'Dict\MeaningController@loadMoreExamples');
        Route::get('meaning/full_new_list', 'Dict\MeaningController@fullNewList');
        Route::get('meaning/up/{id}', 'Dict\MeaningController@up');
        Route::get('meaning/{meaning_id}/add_label/{label_id}', 'Dict\MeaningController@addLabel');

        // Редактор сочетаемости конкретного значения.
        Route::get('meaning/{meaning_id}/collocations/copy', 'Dict\CollocationController@copyForm');
        Route::post('meaning/{meaning_id}/collocations/copy', 'Dict\CollocationController@copySelected');
        Route::get('meaning/{meaning_id}/collocations/search', 'Dict\CollocationController@search');
        Route::post('meaning/{meaning_id}/collocations/{collocation_id}/examples', 'Dict\CollocationExampleController@store')->where('meaning_id', '[0-9]+')->where('collocation_id', '[0-9]+');
        Route::delete('meaning/{meaning_id}/collocations/{collocation_id}/examples/{example_id}', 'Dict\CollocationExampleController@destroy')->where('meaning_id', '[0-9]+')->where('collocation_id', '[0-9]+')->where('example_id', '[0-9]+');
        Route::put('meaning/{meaning_id}/collocations/{collocation_id}', 'Dict\CollocationController@update');
        Route::delete('meaning/{meaning_id}/collocations/{collocation_id}', 'Dict\CollocationController@destroy');
        Route::get('meaning/{meaning_id}/collocations', 'Dict\CollocationController@index');
        Route::post('meaning/{meaning_id}/collocations', 'Dict\CollocationController@store');
        Route::get('meaning/{meaning_id}/collocations/{collocation_id}/examples', 'Dict\CollocationExampleController@index')->where('meaning_id', '[0-9]+')->where('collocation_id', '[0-9]+');

        Route::get('meaning/{meaning_id}/examples/actions/{text_id}_{w_id}', 'Library\MeaningExampleController@attachmentActions')->where('meaning_id', '[0-9]+')->where('text_id', '[0-9]+')->where('w_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/examples/candidates', 'Library\MeaningCollocationCandidateController@index')->where('meaning_id', '[0-9]+');
        Route::delete('meaning/{meaning_id}/examples/candidates/{collocation_id}', 'Library\MeaningCollocationCandidateController@destroy')->where('meaning_id', '[0-9]+')->where('collocation_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/examples/collocation', 'Dict\ExampleCollocationController@create')->where('meaning_id', '[0-9]+');
        Route::post('meaning/{meaning_id}/examples/collocation', 'Dict\ExampleCollocationController@store')->where('meaning_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/examples/original/{text_id}_{w_id}', 'Library\MeaningExampleController@originalSentence')->where('meaning_id', '[0-9]+')->where('text_id', '[0-9]+')->where('w_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/examples/partner-gramsets', 'Library\MeaningExampleController@partnerGramsets')->where('meaning_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/examples/partners', 'Library\MeaningExampleController@partners')->where('meaning_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/examples/recorded-partners', 'Library\MeaningExampleController@recordedPartners')->where('meaning_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/examples/search', 'Library\MeaningExampleController@index')->where('meaning_id', '[0-9]+')->name('meaning.examples.search');
        Route::post('meaning/{meaning_id}/examples/word/{text_id}_{w_id}/gramset', 'Library\MeaningExampleController@confirmGramset')->where('meaning_id', '[0-9]+')->where('text_id', '[0-9]+')->where('w_id', '[0-9]+');
        Route::post('meaning/{meaning_id}/examples/word/{text_id}_{w_id}/meaning', 'Library\MeaningExampleController@confirmMeaning')->where('meaning_id', '[0-9]+')->where('text_id', '[0-9]+')->where('w_id', '[0-9]+');
        Route::post('meaning/{meaning_id}/examples/word/{text_id}_{w_id}/relevance', 'Library\MeaningExampleController@rateExample')->where('meaning_id', '[0-9]+')->where('text_id', '[0-9]+')->where('w_id', '[0-9]+');
        Route::post('meaning/{meaning_id}/examples/word/{text_id}_{w_id}/reset', 'Library\MeaningExampleController@resetWord')->where('meaning_id', '[0-9]+')->where('text_id', '[0-9]+')->where('w_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/examples/word/{text_id}_{w_id}', 'Library\MeaningExampleController@wordBlock')->where('meaning_id', '[0-9]+')->where('text_id', '[0-9]+')->where('w_id', '[0-9]+');
        Route::get('meaning/{meaning_id}/remove_label/{label_id}', 'Dict\MeaningController@removeLabel');
        Route::get('meaning/{meaning_id}/photo', 'Dict\MeaningController@photo');
        Route::get('meaning/{id}/edit', 'Dict\MeaningController@edit');
        Route::get('meaning/{id}/update', 'Dict\MeaningController@update');

        Route::get('pos', 'Dict\PartOfSpeechController@index');

        Route::get('reverse_lemma/', 'Dict\ReverseLemmaController@index');
        Route::get('reverse_lemma/inflexion_groups', 'Dict\ReverseLemmaController@inflexionGroups');
        Route::get('reverse_lemma/tmpCreateAllReverse', 'Dict\ReverseLemmaController@tmpCreateAllReverse');

        Route::get('synset/edit/new_members', 'Dict\SynsetApiController@newMembersEdit');
        Route::get('synset/members_list', 'Dict\SynsetApiController@membersList');
        Route::get('synset/{id}/edit/potential_members', 'Dict\SynsetApiController@potentialMembersEdit');
        Route::get('synset/{id}/examples/candidates', 'Dict\SynsetController@collocationCandidates')->where('id', '[0-9]+');
        Route::put('synset/{id}/members/order', 'Dict\SynsetApiController@saveMemberOrder')->where('id', '[0-9]+');
        Route::get('synset/{id}/set_status/{status}', 'Dict\SynsetApiController@setStatus');
        Route::get('synset/{id}/remove_meaning/{meaning_id}', 'Dict\SynsetApiController@removeMeaning');

        Route::get('wordform/create', 'Dict\WordformController@create');
        Route::get('wordform/with_multiple_lemmas', 'Dict\WordformController@withMultipleLemmas');

        Route::resource(
            'audio',
            'Dict\AudioController',
            ['names' => [
                'update' => 'audio.update',
                'store' => 'audio.store',
                'destroy' => 'audio.destroy'
            ]]
        );

        Route::resource(
            'concept',
            'Dict\ConceptController',
            ['names' => [
                'update' => 'concept.update',
                'show' => 'concept.show',
                'store' => 'concept.store',
                'destroy' => 'concept.destroy'
            ]]
        );

        Route::resource(
            'concept_category',
            'Dict\ConceptCategoryController',
            ['names' => [
                'update' => 'concept_category.update',
                'store' => 'concept_category.store',
                'destroy' => 'concept_category.destroy'
            ]]
        );

        Route::resource(
            'dialect',
            'Dict\DialectController',
            ['names' => [
                'update' => 'dialect.update',
                'store' => 'dialect.store',
                'destroy' => 'dialect.destroy'
            ]]
        );

        Route::resource(
            'gram',
            'Dict\GramController',
            ['names' => [
                'update' => 'gram.update',
                'store' => 'gram.store',
                'destroy' => 'gram.destroy'
            ]]
        );

        Route::resource(
            'gramset',
            'Dict\GramsetController',
            ['names' => [
                'update' => 'gramset.update',
                'store' => 'gramset.store',
                'destroy' => 'gramset.destroy'
            ]]
        );

        Route::resource(
            'gramset_category',
            'Dict\GramsetCategoryController',
            ['names' => [
                'update' => 'gramset_category.update',
                'store' => 'gramset_category.store',
                'destroy' => 'gramset_category.destroy'
            ]]
        );

        Route::resource(
            'label',
            'Dict\LabelController',
            ['names' => [
                'index' => 'label.index',
                'update' => 'label.update',
                'show' => 'label.show',
                'store' => 'label.store',
                'destroy' => 'label.destroy'
            ]]
        );

        Route::resource(
            'lang',
            'Dict\LangController',
            ['names' => [
                'update' => 'lang.update',
                'store' => 'lang.store',
                'destroy' => 'lang.destroy'
            ]]
        );

        Route::resource(
            'lemma',
            'Dict\LemmaController',
            ['names' => [
                'index' => 'lemma.index',
                'update' => 'lemma.update',
                'store' => 'lemma.store',
                'show' => 'lemma.show',
                'create' => 'lemma.create',
                'destroy' => 'lemma.destroy'
            ]]
        );

        /*        Route::resource('lemma_wordform', 'Dict\LemmaWordformController',
                       ['names' => ['update' => 'lemma_wordform.update',
                                    'store' => 'lemma_wordform.store',
                                    'destroy' => 'lemma_wordform.destroy']]); */

        Route::resource(
            'pos',
            'Dict\PartOfSpeechController',
            ['names' => [
                'update' => 'pos.update',
                'store' => 'pos.store',
                'destroy' => 'pos.destroy'
            ]]
        );

        Route::resource(
            'relation',
            'Dict\RelationController',
            ['names' => [
                'update' => 'relation.update',
                'store' => 'relation.store',
                'destroy' => 'relation.destroy'
            ]]
        );

        Route::resource(
            'synset',
            'Dict\SynsetController',
            ['names' => [
                'update' => 'synset.update',
                'store' => 'synset.store',
                'create' => 'synset.create',
                'destroy' => 'synset.destroy'
            ]]
        );

        Route::resource(
            'syntype',
            'Dict\SyntypeController',
            ['names' => [
                'update' => 'syntype.update',
                'store' => 'syntype.store',
                'destroy' => 'syntype.destroy'
            ]]
        );

        Route::resource(
            'wordform',
            'Dict\WordformController',
            ['names' => ['update' => 'wordform.update']]
        );
    }
);
