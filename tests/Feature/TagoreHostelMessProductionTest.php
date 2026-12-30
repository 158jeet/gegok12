<?php

namespace Tests\\Feature;

use App\\Models\\User;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TestCase;

class TagoreHostelMessProductionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    public function test_recipe_production_deducts_scaled_stock_and_records_consumption_atomically(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $itemId=DB::table('tagore_hostel_mess_stock_items')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Production Rice '.bin2hex(random_bytes(3)),
            'unit'=>'kg','quantity'=>20,'reorder_level'=>2,'unit_cost'=>50,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->post(route('tagore.hostel-mess.recipes.store'),[
            'institution_id'=>$institution->id,'name'=>'QA Standard Lunch '.bin2hex(random_bytes(3)),
            'meal_slot'=>'lunch','serving_unit'=>'portion','base_servings'=>100,
            'lines'=>[['stock_item_id'=>$itemId,'quantity_per_batch'=>10]],
        ])->assertRedirect()->assertSessionHas('success');
        $recipe=DB::table('tagore_hostel_mess_recipes')->where('institution_id',$institution->id)->orderByDesc('id')->firstOrFail();
        $this->actingAs($owner)->post(route('tagore.hostel-mess.production.store'),[
            'institution_id'=>$institution->id,'recipe_id'=>$recipe->id,'production_date'=>today()->toDateString(),
            'servings'=>150,'client_reference'=>'QA-MEAL-'.bin2hex(random_bytes(4)),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertEquals(5.000,(float)DB::table('tagore_hostel_mess_stock_items')->where('id',$itemId)->value('quantity'));
        $movement=DB::table('tagore_hostel_mess_stock_movements')->where('stock_item_id',$itemId)->where('movement_type','consumed')->firstOrFail();
        $this->assertEquals(15.000,(float)$movement->quantity);
        $this->assertSame((int)$owner->id,(int)$movement->performed_by);
    }

    public function test_insufficient_ingredient_stock_rejects_the_entire_meal_production(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $itemId=DB::table('tagore_hostel_mess_stock_items')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Low Stock '.bin2hex(random_bytes(3)),
            'unit'=>'kg','quantity'=>1,'reorder_level'=>0,'unit_cost'=>20,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_hostel_mess_recipes')->insert([
            'institution_id'=>$institution->id,'name'=>'QA Insufficient Recipe '.bin2hex(random_bytes(3)),
            'meal_slot'=>'dinner','serving_unit'=>'portion','base_servings'=>10,'active'=>true,
            'created_by'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $recipeId=DB::table('tagore_hostel_mess_recipes')->where('institution_id',$institution->id)->orderByDesc('id')->value('id');
        DB::table('tagore_hostel_mess_recipe_lines')->insert([
            'recipe_id'=>$recipeId,'stock_item_id'=>$itemId,'quantity_per_batch'=>2,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->post(route('tagore.hostel-mess.production.store'),[
            'institution_id'=>$institution->id,'recipe_id'=>$recipeId,'production_date'=>today()->toDateString(),
            'servings'=>10,'client_reference'=>'QA-LOW-'.bin2hex(random_bytes(4)),
        ])->assertSessionHasErrors();
        $this->assertEquals(1.000,(float)DB::table('tagore_hostel_mess_stock_items')->where('id',$itemId)->value('quantity'));
        $this->assertDatabaseMissing('tagore_hostel_mess_production_runs',['recipe_id'=>$recipeId]);
        $this->assertDatabaseMissing('tagore_hostel_mess_stock_movements',['stock_item_id'=>$itemId,'movement_type'=>'consumed']);
    }
}
