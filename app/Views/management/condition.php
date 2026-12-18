<main class="page-wrap"><h1>Equipment condition</h1>
<p>Damaged stock is the current balance. Damage and repairs recorded are cumulative units across all adjustments.</p>
<section class="panel"><?=view('includes/table',['columns'=>['name','total_stock','damaged_stock','company_hold_stock','damage_recorded','repairs_recorded'],'rows'=>$rows,'link'=>'/management/equipment/'])?></section>
</main>
