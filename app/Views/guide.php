<main class="page-wrap guide">
<span class="eyebrow">PeakGear Rent</span><h1><?=esc($title)?></h1>
<?php if ($slug==='how-it-works'): ?>
<img class="panorama" src="/assets/images/camp.webp" alt="Morning light through the tent door">
<?php foreach ([
    'Choose your dates'=>'Set pickup and return dates in the catalogue. The available count covers every day of your trip, including the return date.',
    'Pack your cart'=>'Open an item to estimate the cost for your group. Log in as a Hiker and add your chosen quantities. All items share the same dates.',
    'Book and save your slip'=>'Review the total and confirm. The cart does not hold stock. Download your slip from My bookings after confirmation.',
    'Collect your kit'=>'Confirm arrangements with the rental team before travelling. Have your reference ready and check each item together during the booked period.',
    'Return for inspection'=>'Bring everything back together by the due date. Point out any damage. Staff record the inspection and close the rental.'
] as $step=>$text): ?>
<h2><?=esc($step)?></h2><p><?=esc($text)?></p>
<?php endforeach ?>
<a class="btn btn-green" href="/equipment">Explore equipment →</a>
<?php elseif ($slug==='about'): ?>
<img class="panorama" src="/assets/images/mountain-landscape.jpg" alt="A trail overlooking a mountain valley">
<h2>Make room for the outdoors</h2>
<p>A spare tent can spend most of the year in a cupboard. We want it to spend more nights under the stars.</p>
<p>PeakGear Rent brings camping and hiking equipment into one shared catalogue. A day hike calls for a different pack than a long trek. Choose what fits this trip, check the cost by day and return it for inspection when you get back.</p>
<a href="/how-it-works">How renting works →</a>
<?php elseif ($slug==='contact'): ?>
<h2>Planning a trip?</h2>
<p>Include your pickup and return dates, the equipment names and how many units you need. For an existing rental, include the booking reference from your slip. Never send passwords or payment details.</p>
<?php if ($email): ?><a class="btn btn-green" href="mailto:<?=esc($email)?>"><?=esc($email)?></a>
<?php else: ?><p class="panel">Contact email and collection details are awaiting confirmation from the owner.</p><?php endif ?>
<p><a href="/faq">Read the FAQ</a> or <a href="/bookings">find a booking</a>.</p>
<?php elseif ($slug==='faq'): ?>
<?php foreach ([
    'Can I browse without signing in?'=>'Yes. You need a Hiker account to add items and book.',
    'How many days will I pay for?'=>'We charge the difference between the dates, with a one-day minimum. Friday to Sunday costs two days, and Friday to Friday costs one.',
    'Why does availability change?'=>'Other bookings, late returns, damaged equipment and company holds affect the count. We check again when you confirm.',
    'Can I change my dates?'=>'In the cart, change dates for the whole kit. After booking you can cancel a confirmed rental and book again, subject to availability.',
    'Where is my receipt?'=>'My bookings includes a downloadable rental slip. It confirms the rental details and does not certify payment.',
    'Can I return one item early?'=>'The system records a complete return and inspection for the whole booking. Please arrange exceptions with staff.'
] as $question=>$answer): ?>
<details><summary><?=esc($question)?></summary><p><?=esc($answer)?></p></details>
<?php endforeach ?>
<?php elseif ($slug==='rental-policy'): ?>
<h2>Rates and availability</h2>
<p>Daily RM rate × quantity × calendar days between pickup and return, with a one-day minimum. Both dates reserve inventory. The rate recorded at booking stays with your rental.</p>
<h2>Cancellation and pickup</h2>
<p>Cancel a confirmed booking from My bookings before collection. Staff can record pickup only during the reserved period and while physical stock is available.</p>
<h2>Returns and damage</h2>
<p>Return all equipment by the due date. A collected rental becomes overdue the following day. Staff inspect each line on return and remove damaged units from circulation until repaired.</p>
<p>Collection logistics, missed pickups, fees, refunds and damage liability require owner approval. No automatic late or damage fee is calculated here.</p>
<?php else: ?>
<p class="panel">Draft for owner and legal review before publication.</p>
<?php if ($slug==='privacy'): ?>
<h2>What the service records</h2>
<p>Account records include your name, email address, phone and emergency contact number, and a password hash. Please obtain permission before providing another person’s number.</p>
<p>Session cookies keep you signed in and connect your cart and dates to your browser. Sign-in limits use your network address. Technical logs may include request details.</p>
<h2>Rental administration</h2>
<p>Authorised staff use contact and booking details for collections and returns. Rental history includes prices, dates and inspection notes. Downloaded slips and reports may contain personal information.</p>
<p>You can update profile details in your account. The owner must confirm retention, hosting providers, data rights procedures and a privacy contact before publication.</p>
<?php else: ?>
<h2>Using your account</h2><p>Keep your password private, provide accurate contact details and check the dates and quantities before confirming.</p>
<h2>Your booking</h2><p>Stock is checked on confirmation. The rental slip records your booking and total. No online payment is taken. See the <a href="/rental-policy">rental policy</a> for collection, cancellation and return rules.</p>
<p>Payment arrangements, liability, disputes and applicable law await owner and legal review.</p>
<?php endif; endif ?>
</main>
