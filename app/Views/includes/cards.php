<div class="products">
<?php foreach ($items as $gear): ?>
<a class="product" href="/equipment/<?=intval($gear['id'])?>">
<img loading="lazy" src="<?=esc(gearPhoto($gear))?>" alt="">
<small><?=esc($gear['category'])?></small>
<h3><?=esc($gear['name'])?></h3>
<strong>RM <?=esc($gear['daily_rate'])?></strong> / day
<?php if (isset($gear['available'])): ?>
<div class="stock"><?=$gear['available']?> available for your dates</div>
<?php endif ?>
</a>
<?php endforeach ?>
</div>
