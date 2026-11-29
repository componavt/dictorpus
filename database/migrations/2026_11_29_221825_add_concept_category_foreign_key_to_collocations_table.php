<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddConceptCategoryForeignKeyToCollocationsTable extends Migration
{
    const FOREIGN_KEY = 'collocations_category_restrict_fk';

    public function up()
    {
        $keys = DB::select("
        SELECT k.CONSTRAINT_NAME, r.DELETE_RULE
        FROM information_schema.KEY_COLUMN_USAGE AS k
        JOIN information_schema.REFERENTIAL_CONSTRAINTS AS r
          ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
         AND r.TABLE_NAME = k.TABLE_NAME
         AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
        WHERE k.TABLE_SCHEMA = DATABASE()
          AND k.TABLE_NAME = 'collocations'
          AND k.COLUMN_NAME = 'concept_category_id'
          AND k.REFERENCED_TABLE_SCHEMA = DATABASE()
          AND k.REFERENCED_TABLE_NAME = 'concept_categories'
          AND k.REFERENCED_COLUMN_NAME = 'id'
    ");

        foreach ($keys as $key) {
            if (!in_array($key->DELETE_RULE, ['RESTRICT', 'NO ACTION'], true)) {
                throw new \RuntimeException('Existing collocations category foreign key has an unexpected DELETE_RULE.');
            }
        }
        if ($keys) {
            return;
        }

        Schema::table('collocations', function (Blueprint $table) {
            $table->foreign('concept_category_id', self::FOREIGN_KEY)
                ->references('id')->on('concept_categories')->onDelete('restrict');
        });
    }

    public function down()
    {
        $keys = DB::select("
        SELECT CONSTRAINT_NAME
        FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'collocations'
          AND CONSTRAINT_NAME = ?
    ", [self::FOREIGN_KEY]);

        if ($keys) {
            Schema::table('collocations', function (Blueprint $table) {
                $table->dropForeign(self::FOREIGN_KEY);
            });
        }
    }
}
