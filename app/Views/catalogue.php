<main class="page-wrap">
<span class="eyebrow">Plan your trip</span><h1>Equipment catalogue</h1>
<form class="panel filters" data-dates>
<label>Search<input class="form-control" name="q" value="<?=esc(queryValue('q'))?>" placeholder="Tent, stove…"></label>
<label>Category<select class="form-select" name="category"><option value="">All categories</option>
<?php foreach (\App\Controllers\Shop::CATEGORIES as $cat): ?><option <?=queryValue('category')===$cat?'selected':''?>><?=esc($cat)?></option><?php endforeach ?>
</select></label>
<?=view('includes/dates',compact('start','end'))?>
<?php foreach (['min','max'] as $field): ?>
<label><?=ucfirst($field)?> RM/day<input type="number" min="0" step=".01" max="99999999.99" class="form-control" name="<?=$field?>" value="<?=esc(queryValue($field))?>"></label>
<?php endforeach ?>
<label>Sort by<select class="form-select" name="sort">
<?php foreach ([''=>'Name','low'=>'Lowest price','high'=>'Highest price'] as $key=>$name): ?>
<option value="<?=$key?>" <?=queryValue('sort')===$key?'selected':''?>><?=$name?></option><?php endforeach ?>
</select></label>
<button class="btn btn-green">Apply filters</button><a class="btn" href="/equipment?pickup=<?=date('Y-m-d')?>&amp;due=<?=date('Y-m-d')?>">Reset</a>
</form>
<p><?=$count?> results · <?=esc($start)?> to <?=esc($end)?> · <?=$days?> billable day(s)</p>
<?php if (!$items): ?><h2>No gear matches these filters.</h2><a href="/equipment">Browse all equipment</a><?php endif ?>
<?=view('includes/cards',compact('items'))?>
<?=view('includes/pages',compact('pages','page'))?>
</main>
