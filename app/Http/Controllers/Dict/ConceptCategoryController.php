<?php

namespace App\Http\Controllers\Dict;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

use App\Http\Controllers\Controller;

use App\Models\Dict\ConceptCategory;

class ConceptCategoryController extends Controller
{
    /**
     * Instantiate a new new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth:ref.edit,/dict/concept_category', ['only' => ['create', 'store', 'edit', 'update', 'destroy']]);
    }

    public function index(Request $request)
    {
        $category_rows = ConceptCategory::getTreeRows(
            ConceptCategory::select('concept_categories.*')
                ->selectRaw('(SELECT COUNT(*) FROM concepts WHERE concepts.concept_category_id = concept_categories.id) AS concepts_count')
                ->orderBy('sequence_number')->orderBy('id')->get()
        );

        return view('dict.concept_category.index', compact('category_rows'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('dict.concept_category.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->validate($request, [
            'id' => 'required|max:4',
            'name_en'  => 'max:75',
            'name_ru'  => 'required|max:75',
        ]);

        $concept_category = ConceptCategory::create($request->all());

        return Redirect::to('/dict/concept_category/')
            ->withSuccess(trans('messages.created_success'));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        return Redirect::to('/dict/concept_category/');
    }

    public function edit($id)
    {
        $concept_category = ConceptCategory::findOrFail($id);
        $parent_values = ConceptCategory::getParentList($concept_category->id);

        return view('dict.concept_category.edit', compact('concept_category', 'parent_values'));
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'name_en' => 'max:75',
            'name_ru' => 'required|max:75',
            'parent_id' => 'string|max:4',
            'sequence_number' => 'required|integer|between:0,65535',
        ]);

        $saved = DB::transaction(function () use ($request, $id) {
            // Все изменения родителей берут блокировки в одном порядке.
            ConceptCategory::orderBy('id')->lockForUpdate()->get(['id']);
            $category = ConceptCategory::findOrFail($id);
            $parentId = $request->input('parent_id');
            $parent = null;
            if ($parentId !== null && $parentId !== '') {
                $parent = ConceptCategory::find($parentId);
                if (!$parent) {
                    return false;
                }
            }

            $seen = [':'.$category->id => true];
            for ($node = $parent; $node; $node = $node->parent) {
                $key = ':'.$node->id;
                if (isset($seen[$key])) {
                    return false;
                }
                $seen[$key] = true;
            }

            $category->fill([
                'name_en' => (string) $request->input('name_en'),
                'name_ru' => $request->input('name_ru'),
                'parent_id' => $parent ? $parent->id : null,
                'sequence_number' => (int) $request->input('sequence_number'),
            ])->save();

            return true;
        });

        if (!$saved) {
            return Redirect::back()->withInput()->withErrors([
                'parent_id' => 'Выбранная категория не может быть родителем.',
            ]);
        }

        return Redirect::to('/dict/concept_category/')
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
        $status_code = 200;
        $result = [];
        if ($id != "") {
            try {
                $concept_category = ConceptCategory::whereId($id)->first();
                if ($concept_category) {
                    $concept_category_name = $concept_category->name;
                    $concept_category->delete();
                    $result['message'] = trans('dict.category_removed', ['name' => $concept_category_name]);
                } else {
                    $error = true;
                    $result['error_message'] = trans('messages.record_not_exists');
                }
            } catch (\Exception $ex) {
                $error = true;
                $status_code = $ex->getCode();
                $result['error_code'] = $ex->getCode();
                $result['error_message'] = $ex->getMessage();
            }
        } else {
            $error = true;
            $status_code = 400;
            $result['message'] = 'Request data is empty';
        }

        if ($error) {
            return Redirect::to('/dict/concept_category/')
                ->withErrors($result['error_message']);
        } else {
            return Redirect::to('/dict/concept_category/')
                ->withSuccess($result['message']);
        }
    }
}
