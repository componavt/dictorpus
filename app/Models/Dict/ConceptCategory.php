<?php

namespace App\Models\Dict;

use Illuminate\Database\Eloquent\Model;

class ConceptCategory extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'name_en', 'name_ru', 'parent_id', 'sequence_number'];

    use \Venturecraft\Revisionable\RevisionableTrait;

    protected $revisionEnabled = true;
    protected $revisionCleanup = true; //Remove old revisions (works only when used with $historyLimit)
    protected $historyLimit = 500; //Stop tracking revisions after 500 changes have been made.
    protected $revisionCreationsEnabled = true; // By default the creation of a new model is not stored as a revision. Only subsequent changes to a model is stored.

    public static function boot()
    {
        parent::boot();
    }

    use \App\Traits\Methods\getNameAttribute;

    // Has Many Relations
    use \App\Traits\Relations\HasMany\Concepts;

    public function getSectionAttribute(): String
    {
        return trans("dict.concept_section_" . substr($this->id, 0, 1));
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public static function getTreeRows($categories)
    {
        $children = [];
        foreach ($categories as $category) {
            $children[$category->parent_id === null ? '' : ':' . $category->parent_id][] = $category;
        }

        $rows = [];
        $walk = function ($key, $depth) use (&$walk, &$rows, $children) {
            foreach ($children[$key] ?? [] as $category) {
                $rows[] = ['category' => $category, 'depth' => $depth];
                $walk(':' . $category->id, $depth + 1);
            }
        };
        $walk('', 0);

        return $rows;
    }

    public static function getList()
    {
        $list = [];
        foreach (self::getTreeRows(self::orderBy('sequence_number')->orderBy('id')->get()) as $row) {
            $category = $row['category'];
            $prefix = $row['depth'] ? str_repeat('—', $row['depth']) . ' ' : '';
            $list[$category->id] = $prefix . $category->name;
        }

        return $list;
    }

    public static function getRootIds()
    {
        return self::whereNull('parent_id')->pluck('id')->map(function ($id) {
            return (string) $id;
        })->all();
    }

    public static function getParentList($id)
    {
        $list = ['' => '—'];
        $skipDepth = null;
        foreach (self::getTreeRows(self::orderBy('sequence_number')->orderBy('id')->get()) as $row) {
            $category = $row['category'];
            $depth = $row['depth'];
            if ($skipDepth !== null && $depth > $skipDepth) {
                continue;
            }
            $skipDepth = null;
            if ((string) $category->id === (string) $id) {
                $skipDepth = $depth;
                continue;
            }
            $list[$category->id] = ($depth ? str_repeat('—', $depth) . ' ' : '')
                . $category->name;
        }

        return $list;
    }

    public static function getBranchIds($id)
    {
        if ((!is_string($id) && !is_int($id)) || $id === '') {
            return [];
        }

        $category = self::find($id);

        return $category ? self::collectBranchIds($category->id, self::get(['id', 'parent_id'])) : [];
    }

    public static function collectBranchIds($id, $categories)
    {
        $children = [];
        foreach ($categories as $category) {
            if ($category->parent_id !== null) {
                $children[':' . $category->parent_id][] = (string) $category->id;
            }
        }

        $ids = [(string) $id];
        $seen = [':' . $id => true];
        for ($i = 0; $i < count($ids); ++$i) {
            foreach ($children[':' . $ids[$i]] ?? [] as $childId) {
                if (!isset($seen[':' . $childId])) {
                    $seen[':' . $childId] = true;
                    $ids[] = $childId;
                }
            }
        }

        return $ids;
    }

    public static function firstFreeNumericId($categories)
    {
        $used = [];
        foreach ($categories as $category) {
            $used[':' . $category->id] = true;
        }
        for ($id = 1; $id <= 9999; ++$id) {
            if (!isset($used[':' . $id])) {
                return (string) $id;
            }
        }

        return null;
    }

    public static function addBranchConceptCounts(array $rows)
    {
        $totals = [];
        for ($i = count($rows) - 1; $i >= 0; --$i) {
            $category = $rows[$i]['category'];
            $key = ':' . $category->id;
            $rows[$i]['has_children'] = isset($totals[$key]);
            $rows[$i]['branch_concepts_count'] = (int) $category->concepts_count + ($totals[$key] ?? 0);

            if ($category->parent_id !== null) {
                $parentKey = ':' . $category->parent_id;
                $totals[$parentKey] = ($totals[$parentKey] ?? 0) + $rows[$i]['branch_concepts_count'];
            }
        }

        return $rows;
    }

    public static function addNumbering(array $rows)
    {
        $numbers = [];
        foreach ($rows as $i => $row) {
            $category = $row['category'];
            $parentKey = ':' . $category->parent_id;
            $prefix = $category->parent_id !== null && isset($numbers[$parentKey]) ? $numbers[$parentKey] . '.' : '';
            $numbers[':' . $category->id] = $prefix . $category->sequence_number;
            $rows[$i]['number'] = $numbers[':' . $category->id];
        }

        return $rows;
    }
}
