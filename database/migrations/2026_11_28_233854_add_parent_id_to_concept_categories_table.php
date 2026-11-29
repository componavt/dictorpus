<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

class AddParentIdToConceptCategoriesTable extends Migration
{
    public function up()
    {
        Schema::table('concept_categories', function (Blueprint $table) {
            $table->string('parent_id', 4)->nullable()
                ->charset('utf8')->collation('utf8_unicode_ci');
            $table->smallInteger('sequence_number')->unsigned()->default(0);
            $table->index('parent_id');
            $table->foreign('parent_id')->references('id')->on('concept_categories');
        });
        
        $sequence = 0;
        foreach (DB::table('concept_categories')->orderBy('id')->get(['id']) as $category) {
            DB::table('concept_categories')->where('id', $category->id)
                ->update(['sequence_number' => ++$sequence]);
        }
    }

    public function down()
    {
        Schema::table('concept_categories', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropIndex(['parent_id']);
            $table->dropColumn(['parent_id', 'sequence_number']);
        });
    }
}