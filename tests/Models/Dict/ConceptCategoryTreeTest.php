<?php

namespace Tests\Models\Dict;

use App\Models\Dict\ConceptCategory;

class ConceptCategoryTreeTest extends \PHPUnit_Framework_TestCase
{
    public function testTreeKeepsParentBeforeChildrenAndPreservesStringCodes()
    {
        $categories = [
            (object) ['id' => '0012', 'parent_id' => '12'],
            (object) ['id' => '12', 'parent_id' => 'A1'],
            (object) ['id' => 'A1', 'parent_id' => null],
            (object) ['id' => 'B1', 'parent_id' => null],
        ];

        $actual = array_map(function ($row) {
            return [$row['category']->id, $row['depth']];
        }, ConceptCategory::getTreeRows($categories));

        $this->assertSame([['A1', 0], ['12', 1], ['0012', 2], ['B1', 0]], $actual);
    }

    public function testBranchIncludesSelectedCategoryAndAllDescendantsOnly()
    {
        $categories = [
            (object) ['id' => 'A1', 'parent_id' => null],
            (object) ['id' => '12', 'parent_id' => 'A1'],
            (object) ['id' => '0012', 'parent_id' => '12'],
            (object) ['id' => 'B1', 'parent_id' => null],
        ];

        $this->assertSame(['A1', '12', '0012'], ConceptCategory::collectBranchIds('A1', $categories));
        $this->assertSame(['12', '0012'], ConceptCategory::collectBranchIds('12', $categories));
        $this->assertSame(['0012'], ConceptCategory::collectBranchIds('0012', $categories));
    }

    public function testFirstFreeNumericIdStartsAtOne()
    {
        $this->assertSame('1', ConceptCategory::firstFreeNumericId([]));
    }

    public function testFirstFreeNumericIdSkipsOccupiedCodesWithoutCastingLegacyIds()
    {
        $categories = [
            (object) ['id' => 'A1'],
            (object) ['id' => '1'],
            (object) ['id' => '3'],
            (object) ['id' => '02'],
        ];

        $this->assertSame('2', ConceptCategory::firstFreeNumericId($categories));
    }

    public function testBranchConceptCountsIncludeGrandchildren()
    {
        $categories = [
            (object) ['id' => 'A', 'parent_id' => null, 'concepts_count' => 3],
            (object) ['id' => 'B', 'parent_id' => 'A', 'concepts_count' => 0],
            (object) ['id' => 'C', 'parent_id' => 'B', 'concepts_count' => 9],
            (object) ['id' => 'D', 'parent_id' => null, 'concepts_count' => 4],
        ];

        $rows = ConceptCategory::addBranchConceptCounts(ConceptCategory::getTreeRows($categories));

        $this->assertSame([12, 9, 9, 4], array_column($rows, 'branch_concepts_count'));
        $this->assertSame([true, true, false, false], array_column($rows, 'has_children'));
    }

    public function testNumberingJoinsParentAndOwnSequenceNumbers()
    {
        $categories = [
            (object) ['id' => 'A', 'parent_id' => null, 'sequence_number' => 1],
            (object) ['id' => 'B', 'parent_id' => null, 'sequence_number' => 2],
            (object) ['id' => 'A1', 'parent_id' => 'A', 'sequence_number' => 1],
            (object) ['id' => 'A2', 'parent_id' => 'A', 'sequence_number' => 2],
            (object) ['id' => 'B1', 'parent_id' => 'B', 'sequence_number' => 1],
        ];

        $rows = ConceptCategory::addNumbering(ConceptCategory::getTreeRows($categories));

        $this->assertSame(['1', '1.1', '1.2', '2', '2.1'], array_column($rows, 'number'));
    }
}
