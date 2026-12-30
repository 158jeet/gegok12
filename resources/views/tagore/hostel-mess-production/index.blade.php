@extends('layouts.app')
@section('base-content')
<div class="container-fluid py-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div><h1 class="h3 mb-1">Mess recipes & meal production</h1><p class="text-muted mb-0">Standard ingredient quantities, planned servings and actual stock consumption.</p></div>
    <form method="GET"><select name="institution_id" class="form-select" onchange="this.form.submit()">@foreach($institutions as $i)<option value="{{ $i->id }}" @selected($institutionId===$i->id)>{{ $i->display_name }}</option>@endforeach</select></form>
  </div>
  <div class="row g-3">
    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="h5">Create recipe</h2>
      <form method="POST" action="{{ route('tagore.hostel-mess.recipes.store') }}">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <label class="form-label">Recipe name</label><input class="form-control mb-2" name="name" required maxlength="160">
        <div class="row"><div class="col"><label class="form-label">Meal slot</label><select class="form-select mb-2" name="meal_slot"><option value="breakfast">Breakfast</option><option value="lunch">Lunch</option><option value="evening_snacks">Evening snacks</option><option value="dinner">Dinner</option></select></div><div class="col"><label class="form-label">Base servings</label><input class="form-control mb-2" type="number" min="1" name="base_servings" value="100" required></div></div>
        <label class="form-label">Serving unit</label><input class="form-control mb-2" name="serving_unit" value="portion" required>
        <h3 class="h6 mt-3">Ingredients (quantities for the base servings)</h3>
        @for($n=0;$n<8;$n++)<div class="row g-2 mb-2"><div class="col-7"><select class="form-select" name="lines[{{ $n }}][stock_item_id]" @required($n===0)><option value="">Select stock item</option>@foreach($items as $item)<option value="{{ $item->id }}">{{ $item->name }} ({{ $item->unit }})</option>@endforeach</select></div><div class="col-5"><input class="form-control" type="number" step="0.001" min="0.001" name="lines[{{ $n }}][quantity_per_batch]" placeholder="Quantity" @required($n===0)></div></div>@endfor
        <button class="btn btn-primary mt-2">Save recipe</button>
      </form>
    </div></div></div>
    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="h5">Record meal production</h2>
      <form method="POST" action="{{ route('tagore.hostel-mess.production.store') }}">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <label class="form-label">Recipe</label><select class="form-select mb-2" name="recipe_id" required>@foreach($recipes->where('active',true) as $r)<option value="{{ $r->id }}">{{ $r->name }} · {{ ucfirst(str_replace('_',' ',$r->meal_slot)) }}</option>@endforeach</select>
        <div class="row"><div class="col"><label class="form-label">Production date</label><input class="form-control mb-2" type="date" name="production_date" value="{{ today()->toDateString() }}" required></div><div class="col"><label class="form-label">Actual servings</label><input class="form-control mb-2" type="number" min="1" name="servings" required></div></div>
        <label class="form-label">Unique kitchen reference</label><input class="form-control mb-2" name="client_reference" maxlength="100" required value="MEAL-{{ now()->format('Ymd-His') }}">
        <label class="form-label">Notes / variance</label><textarea class="form-control mb-2" name="notes" rows="2"></textarea>
        <p class="small text-muted">All ingredients are checked before any deduction. If stock is insufficient, the entire posting is rejected.</p>
        <button class="btn btn-primary">Post production & consume stock</button>
      </form>
    </div></div></div>
  </div>
  <div class="card mt-3"><div class="card-body"><h2 class="h5">Recipe register</h2><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Recipe</th><th>Meal</th><th>Base servings</th><th>Ingredients</th></tr></thead><tbody>
  @forelse($recipes as $recipe)<tr><td>{{ $recipe->name }}</td><td>{{ ucfirst(str_replace('_',' ',$recipe->meal_slot)) }}</td><td>{{ $recipe->base_servings }}</td><td>@foreach($lines->where('recipe_id',$recipe->id) as $line){{ $line->item_name }}: {{ $line->quantity_per_batch }} {{ $line->unit }}@if(!$loop->last), @endif @endforeach</td></tr>@empty<tr><td colspan="4">No recipes registered.</td></tr>@endforelse
  </tbody></table></div></div></div>
  <div class="card mt-3"><div class="card-body"><h2 class="h5">Production history</h2><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Meal</th><th>Recipe</th><th>Servings</th><th>Cost</th><th>Recorded by</th><th>Reference</th></tr></thead><tbody>
  @forelse($runs as $run)<tr><td>{{ $run->production_date }}</td><td>{{ ucfirst(str_replace('_',' ',$run->meal_slot)) }}</td><td>{{ $run->recipe_name }}</td><td>{{ $run->servings }}</td><td>₹{{ number_format($run->total_cost,2) }}</td><td>{{ $run->recorder_name }}</td><td>{{ $run->client_reference }}</td></tr>@empty<tr><td colspan="7">No production runs recorded.</td></tr>@endforelse
  </tbody></table></div></div></div>
</div>
@endsection
