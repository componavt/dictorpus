<?php

namespace App\Http\Controllers\Dict;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $this->middleware(
            'auth:ref.edit,/dict/concept_category',
            ['only' => ['create', 'destroy', 'edit', 'move', 'store', 'update']]
        );
    }

    public function index(Request $request)
    {
        $category_rows = ConceptCategory::getTreeRows(
            ConceptCategory::select('concept_categories.*')
                ->selectRaw('(SELECT COUNT(*) FROM concepts WHERE concepts.concept_category_id = concept_categories.id) AS concepts_count')
                ->orderBy('sequence_number')->orderBy('id')->get()
        );

        $siblings = [];
        foreach ($category_rows as $i => $row) {
            $siblings[':' . $row['category']->parent_id][] = $i;
        }
        foreach ($siblings as $indexes) {
            $last = count($indexes) - 1;
            foreach ($indexes as $position => $i) {
                $category_rows[$i]['can_move_up'] = $position > 0;
                $category_rows[$i]['can_move_down'] = $position < $last;
            }
        }

        $category_rows = ConceptCategory::addBranchConceptCounts($category_rows);
        $category_rows = ConceptCategory::addNumbering($category_rows);

        return view('dict.concept_category.index', compact('category_rows'));
    }

    public function create()
    {
        $parent_values = ConceptCategory::getParentList(null);

        return view('dict.concept_category.create', compact('parent_values'));
    }

    public function store(Request $request)
    {
        $sequence = $request->input('sequence_number');
        $rules = [
            'name_en' => 'max:75',
            'name_ru' => 'required|max:75',
            'parent_id' => 'string|max:4',
        ];
        if ($sequence !== null && $sequence !== '') {
            $rules['sequence_number'] = 'integer|between:0,65535';
        }
        $this->validate($request, $rules);

        for ($attempt = 1;; ++$attempt) {
            try {
                $errors = DB::transaction(function () use ($request, $sequence) {
                    $categories = ConceptCategory::orderBy('id')->lockForUpdate()->get(['id']);
                    $id = ConceptCategory::firstFreeNumericId($categories);
                    if ($id === null) {
                        return ['id' => 'Закончились свободные номера для новых категорий.'];
                    }

                    $parentId = $request->input('parent_id');
                    if ($parentId !== null && $parentId !== '') {
                        $parent = ConceptCategory::find($parentId);
                        if (!$parent) {
                            return ['parent_id' => 'Выбранная родительская категория не существует.'];
                        }
                        $parentId = $parent->id;
                    } else {
                        $parentId = null;
                    }

                    $number = $sequence;
                    if ($number === null || $number === '') {
                        $siblings = $parentId === null
                            ? ConceptCategory::whereNull('parent_id')
                            : ConceptCategory::where('parent_id', $parentId);
                        $number = (int) $siblings->max('sequence_number') + 1;
                        if ($number > 65535) {
                            return ['sequence_number' => 'Достигнут предел. Укажи порядковый номер вручную.'];
                        }
                    }

                    ConceptCategory::create([
                        'id' => $id,
                        'name_en' => (string) $request->input('name_en'),
                        'name_ru' => $request->input('name_ru'),
                        'parent_id' => $parentId,
                        'sequence_number' => (int) $number,
                    ]);

                    return [];
                });
                break;
            } catch (QueryException $e) {
                $info = $e->errorInfo ?? [];
                $duplicateId = (int) ($info[1] ?? 0) === 1062
                    && preg_match('/\bPRIMARY\b/i', $info[2] ?? '')
                    && stripos($e->getSql(), 'insert into `concept_categories`') === 0;

                if (!$duplicateId || $attempt >= 3) {
                    throw $e;
                }
            }
        }

        if ($errors) {
            return Redirect::back()->withInput()->withErrors($errors);
        }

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

            $seen = [':' . $category->id => true];
            for ($node = $parent; $node; $node = $node->parent) {
                $key = ':' . $node->id;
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

    public function destroy($id)
    {
        $url = '/dict/concept_category/';

        $result = DB::transaction(function () use ($id) {
            $category = ConceptCategory::where('id', $id)->lockForUpdate()->first();
            if (!$category) {
                return ['error' => trans('messages.record_not_exists')];
            }

            $references = [];
            if ($category->children()->exists()) {
                $references[] = 'дочерние категории';
            }
            if (DB::table('concepts')->where('concept_category_id', $category->id)->exists()) {
                $references[] = 'понятия';
            }
            if (DB::table('collocations')->where('concept_category_id', $category->id)->exists()) {
                $references[] = 'сочетаемости';
            }
            if ($references) {
                return ['error' => 'Нельзя удалить категорию. На неё ссылаются: ' . implode(', ', $references) . '.'];
            }

            $name = $category->name;
            $category->delete();

            return ['success' => trans('dict.category_removed', ['name' => $name])];
        });

        if (isset($result['error'])) {
            return Redirect::to($url)->withErrors($result['error']);
        }

        return Redirect::to($url)->withSuccess($result['success']);
    }

    public function move(Request $request, $id)
    {
        $this->validate($request, ['direction' => 'required|in:up,down']);
        $offset = $request->input('direction') === 'up' ? -1 : 1;

        DB::transaction(function () use ($id, $offset) {
            $categories = ConceptCategory::orderBy('id')->lockForUpdate()->get(['id']);
            $category = ConceptCategory::findOrFail($id);
            $query = ConceptCategory::whereIn('id', $categories->pluck('id')->all());
            if ($category->parent_id === null) {
                $query->whereNull('parent_id');
            } else {
                $query->where('parent_id', $category->parent_id);
            }
            $siblings = $query->orderBy('sequence_number')->orderBy('id')->get()->all();
            $position = array_search($category->id, array_map(function ($sibling) {
                return $sibling->id;
            }, $siblings), true);

            if ($position === false || !isset($siblings[$position + $offset])) {
                return;
            }

            $target = $position + $offset;
            [$siblings[$position], $siblings[$target]] = [$siblings[$target], $siblings[$position]];
            foreach ($siblings as $i => $sibling) {
                if ((int) $sibling->sequence_number !== $i + 1) {
                    $sibling->sequence_number = $i + 1;
                    $sibling->save();
                }
            }
        });

        return Redirect::to('/dict/concept_category/');
    }
}
