<main class="page-wrap guide<?= $slug==='rental-policy' ? ' rental-flow policy-page' : '' ?>">
<?php if ($slug==='rental-policy'): ?>
<?php $reviewQuote = session('quote'); ?>
<?php if (session('role')==='hiker' && service('request')->getGet('source')==='review' && is_array($reviewQuote) && !empty($reviewQuote['cart']) && $reviewQuote['cart']===session('cart')): ?>
<form method="post" action="<?=esc(base_url('checkout'))?>" class="page-back-form">
<?=csrf_field()?>
<input type="hidden" name="pickup" value="<?=esc($reviewQuote['start'],'attr')?>">
<input type="hidden" name="due" value="<?=esc($reviewQuote['end'],'attr')?>">
<?php foreach ($reviewQuote['cart'] as $id=>$quantity): ?>
<input type="hidden" name="selected[]" value="<?= (int)$id ?>">
<input type="hidden" name="quantities[<?= (int)$id ?>]" value="<?= (int)$quantity ?>">
<?php endforeach ?>
<button type="submit" class="page-back">← Back to booking review</button>
</form>
<?php else: ?>
<a class="page-back" href="<?=esc(base_url(session('role')==='hiker'?'cart':'equipment'))?>" data-policy-back>← Go back</a>
<?php endif ?>
<?php endif ?>
<?php if ($slug==='rental-policy'): ?>
<header class="review-heading"><h1><?=esc($title)?></h1><p>Understand rental charges, collection and returns.</p></header>
<?php else: ?>
<?php
$photo = match ($slug) {
    'how-it-works'=>'shelter.webp', 'gear-guide'=>'traverse.webp', 'about'=>'group.webp',
    'contact'=>'dusk.webp', default=>'mountain-landscape.jpg',
};
echo view('includes/landscape', ['label'=>'PeakGear Rent', 'heading'=>$title, 'photo'=>$photo]);
?>
<nav class="guide-links" aria-label="Rental information">
<?php foreach (['how-it-works'=>'Rental steps', 'gear-guide'=>'Packing guide', 'faq'=>'FAQ', 'contact'=>'Contact'] as $path=>$label): ?>
<a href="/<?=$path?>" <?=$path===$slug?'aria-current="page"':''?>><?=$label?></a>
<?php endforeach ?>
</nav>
<?php endif ?>
<?php if ($slug==='gear-guide'): ?>

<h2>Start with the route</h2>
<p>Check the forecast, daylight and water sources. Share your route with someone at home. Carry enough food, water, layers and a navigation backup.</p>
<?php foreach (['Match tent capacity to your group and check the groundsheet and poles.',
'Try the pack with your layers, water and shared gear inside.',
'Check overnight temperatures and bring insulation for the ground.',
'Adjust both poles before setting out and check the locks.',
'Confirm fuel compatibility and cooking restrictions. Use stoves outside, away from shelters.',
'Test your light before dusk and pack spare power.',
'Separate wet gear from bedding and protect dry clothes.',
'Check first aid supplies, an offline map and your emergency plan.'] as $i=>$tip):
$category=\App\Controllers\Shop::CATEGORIES[$i]; ?>
<div class="packing"><a href="/equipment?category=<?=rawurlencode($category)?>"><?=esc($category)?> →</a><p><?=esc($tip)?></p></div>
<?php endforeach ?>
<?php elseif ($slug==='how-it-works'): ?>
<ol class="rental-steps">
<?php foreach ([
    'Choose your dates'=>'Set pickup and return dates in the catalogue. The available count covers every day of your trip, including the return date.',
    'Pack your cart'=>'Open an item to estimate the cost for your group. Log in as a Hiker and add your chosen quantities. All items share the same dates.',
    'Book and save your slip'=>'Review your total, then pay within one hour to confirm the booking. Your cart alone does not hold stock.',
    'Collect your kit'=>'Confirm arrangements with the rental team before travelling. Have your reference ready and check each item together during the booked period.',
    'Return for inspection'=>'Bring everything back together by the due date. Point out any damage. Staff record the inspection and close the rental.'
] as $step=>$text): ?>
<li><h2><?=esc($step)?></h2><p><?=esc($text)?></p></li>
<?php endforeach ?>
</ol>
<a class="btn btn-green" href="/equipment">Explore equipment →</a>
<?php elseif ($slug==='about'): ?>

<h2>Make room for the outdoors</h2>
<p>A spare tent can spend most of the year in a cupboard. We want it to spend more nights under the stars.</p>
<p>PeakGear Rent brings camping and hiking equipment into one shared catalogue. A day hike calls for a different pack than a long trek. Choose what fits this trip, check the cost by day and return it for inspection when you get back.</p>
<a href="/how-it-works">How renting works →</a>
<?php elseif ($slug==='contact'): ?>
<section class="contact-support" aria-labelledby="support-heading">
<div class="contact-intro"><h2 id="support-heading">How can we help?</h2><p>Get help with equipment rentals, existing bookings and collection arrangements.</p></div>
<div class="contact-grid">
<div class="contact-card">
<span class="contact-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></span>
<h3>Email customer support</h3><p>Have a question? Send us an email.</p>
<?php if ($email): ?><p class="contact-address"><?=esc($email)?></p><a class="btn btn-green contact-action" href="mailto:<?=esc($email, 'attr')?>?subject=PeakGear%20Rental%20Enquiry">Email us <span aria-hidden="true">→</span></a>
<?php else: ?><p>Contact email is awaiting confirmation.</p><?php endif ?>
</div>
<div class="contact-card"><h3>What to include</h3><p>Help us understand your enquiry by including:</p><ul><li>Pickup and return dates</li><li>Equipment names and quantities</li><li>Booking reference, if you have one</li></ul><small>Never send passwords or payment details.</small></div>
</div>
<h2 class="contact-help-title">Quick help</h2>
<div class="contact-grid contact-quick">
<a class="contact-card" href="/faq"><strong>Frequently asked questions <span aria-hidden="true">→</span></strong><p>Find answers to common rental questions.</p></a>
<a class="contact-card" href="/bookings"><strong>My bookings <span aria-hidden="true">→</span></strong><p>View your rentals and booking details.</p></a>
</div>
</section>
<style>
.contact-support{margin-top:2rem}.contact-intro{margin-bottom:1.5rem}.contact-intro h2{margin-bottom:.5rem}.contact-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem}.contact-card{display:flex;flex-direction:column;align-items:flex-start;background:#fff;border:1px solid #d9dfd7;border-radius:16px;padding:clamp(1.25rem,3vw,2rem);min-width:0}.contact-card h3{margin:.8rem 0 .4rem;font-size:1.25rem}.contact-card p{margin:.3rem 0 .8rem}.contact-icon{display:grid;place-items:center;width:48px;height:48px;border-radius:12px;background:#e8eee6;color:#153d2e}.contact-address{font-weight:600;overflow-wrap:anywhere}.contact-action{margin-top:auto;display:inline-flex;align-items:center;justify-content:center;gap:1rem;min-height:44px}.contact-card ul{padding-left:1.25rem;line-height:1.8;margin:.25rem 0 1rem}.contact-card small{color:#526359}.contact-help-title{margin-top:2rem}.contact-quick a{text-decoration:none;color:inherit;transition:border-color .15s,background .15s}.contact-quick a:hover{border-color:#52765e;background:#f2f6f0}.contact-quick strong{display:flex;justify-content:space-between;gap:1rem;width:100%}.contact-quick p{margin-bottom:0}.contact-support a:focus-visible{outline:3px solid #a67c32;outline-offset:3px}@media(max-width:680px){.contact-grid{grid-template-columns:1fr}.contact-action{width:100%}}
</style>
<?php elseif ($slug==='faq'): ?>
<?php foreach ([
    'Can I browse without signing in?'=>'Yes. You need a Hiker account to add items and book.',
    'How many days will I pay for?'=>'We charge the difference between the dates, with a one-day minimum. Friday to Sunday costs two days, and Friday to Friday costs one.',
    'Why does availability change?'=>'Other bookings, late returns, damaged equipment and company holds affect the count. We check again when you confirm.',
    'Can I change my dates?'=>'In the cart, change dates for the whole kit. After booking you can cancel a confirmed rental and book again, subject to availability.',
    'Where is my receipt?'=>'Download a verified payment receipt in Payment History. Your rental slip is available in My bookings.',
    'Can I return one item early?'=>'The system records a complete return and inspection for the whole booking. Please arrange exceptions with staff.'
] as $question=>$answer): ?>
<details><summary><?=esc($question)?></summary><p><?=esc($answer)?></p></details>
<?php endforeach ?>
<?php elseif ($slug==='rental-policy'): ?>
<section class="panel policy-content"><h2>Rates and availability</h2>
<p>Daily RM rate × quantity × calendar days between pickup and return, with a one-day minimum. Both dates reserve inventory. The rate recorded at booking stays with your rental.</p>
<h2>Cancellation and pickup</h2>
<p>Complete payment within one hour of checkout. Unpaid reservations expire automatically. Cancel before collection in My bookings. Staff review paid cancellations for a full refund to the original payment method. Track progress in Payment History. Bring your booking reference for collection during the rental period.</p>
<h2>Returns and damage</h2>
<p>Return all equipment by the due date. A collected rental becomes overdue the following day. Staff inspect each line on return and remove damaged units from circulation until repaired.</p>
<p>Contact the rental team if you miss collection or need to report damage.</p></section>
<?php else: ?>

<?php if ($slug==='privacy'): ?>
<h2>What the service records</h2>
<p>Account records include your name, email address, phone and emergency contact number, and a password hash. Please obtain permission before providing another person’s number.</p>
<p>Session cookies keep you signed in and connect your cart and dates to your browser. Sign-in limits use your network address. Technical logs may include request details.</p>
<h2>Rental administration</h2>
<p>Authorised staff use contact and booking details for collections and returns. Rental history includes prices, dates and inspection notes. Downloaded slips and reports may contain personal information.</p>
<p>You can update profile details in your account. Payments on this site are simulated. No real funds are transferred, and PeakGear does not request card numbers or banking passwords. PeakGear keeps transaction references, payment methods, amounts, payment and refund status, and timestamps. Contact the rental team about your records.</p>
<?php else: ?>
<h2>Using your account</h2><p>Keep your password private, provide accurate contact details and check the dates and quantities before confirming.</p>
<h2>Your booking</h2><p>Stock is checked at checkout. Your booking is confirmed after payment verification. Download a payment receipt in Payment History. See the <a href="/rental-policy">rental policy</a> for collection, cancellation and return rules.</p>
<p>For a payment enquiry, contact the rental team with your transaction reference. Never send card or banking credentials.</p>
<?php endif; endif ?>
</main>
