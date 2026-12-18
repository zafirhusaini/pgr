<main>
<section class="hero">
<picture><source media="(max-width:760px)" srcset="/assets/images/ridge-small.webp"><img fetchpriority="high" src="/assets/images/ridge.webp" alt="Tent on a mountain ridge at sunset"></picture>
<div class="wrap">
<div class="eyebrow">Outdoor equipment rental</div>
<h1>Go further.<br>Carry less<span>.</span></h1>
<p>Rent camping and hiking gear for your next adventure, from a day on the trail to a weekend under the stars.</p>
<a class="btn gold" href="/equipment">Explore equipment <i class="bi bi-arrow-right"></i></a>
</div>
</section>
<div class="wrap">
<form class="finder" action="/equipment" data-dates>
<div><strong>Plan your trip</strong><span>Check gear for your dates</span></div>
<?=view('includes/dates',compact('start','end'))?>
<button class="btn btn-green"><i class="bi bi-search"></i> Find gear</button>
</form>
<section class="block">
<div class="headline"><h2>Browse by category</h2><a href="/equipment">View all gear <i class="bi bi-arrow-right"></i></a></div>
<div class="categories">
<?php foreach (\App\Controllers\Shop::CATEGORIES as $i=>$cat): ?>
<a href="/equipment?category=<?=rawurlencode($cat)?>"><img width="57" height="54" src="/assets/images/gear-<?=$i?>.svg" alt=""><?=esc($cat)?></a>
<?php endforeach ?>
</div></section>
<?php if ($items): ?><section class="block"><span class="eyebrow">On the packing list</span>
<h2>Featured gear</h2><?=view('includes/cards', compact('items'))?></section><?php endif ?>
</div>
<section class="band block" id="how"><div class="wrap">
<h2>How it works</h2>
<div class="row g-4">
<?php foreach (['Choose your dates'=>'See how many units are available for the entire trip before adding gear to your cart.',
'Reserve your gear'=>'Review the daily rates, quantities and total. Confirm once and save your rental slip.',
'Collect and return'=>'Bring your booking reference for collection. Return the full kit by the due date for inspection.'] as $heading=>$copy): ?>
<div class="col-md-4"><h3><?=esc($heading)?></h3><p><?=esc($copy)?></p></div>
<?php endforeach ?>
</div><a href="/how-it-works">Read the rental guide →</a></div></section>
<section class="block wrap split" id="about">
<img class="feature" loading="lazy" alt="A forest campsite viewed from inside a tent" src="/assets/images/camp.webp">
<div><span class="eyebrow">Why rent?</span><h2>More nights outside.<br>Less gear in storage.</h2>
<p>Pack a small tent for a solo escape or make room for friends on the next trip. Renting lets you change your setup without buying and storing a second kit.</p>
<a class="btn btn-green" href="/equipment">Build your kit →</a></div>
</section></main>
