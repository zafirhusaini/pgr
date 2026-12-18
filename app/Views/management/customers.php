<main class="page-wrap"><h1>Customers</h1>
<form class="filters"><label>Name or exact email<input class="form-control" name="q" value="<?=esc(queryValue('q'))?>"></label><button class="btn btn-green">Search</button></form>
<p>Select a customer to view their rental history.</p>
<section class="panel">
<?=view('includes/table',['columns'=>['id','name','bookings','latest_booking'],'rows'=>$rows,'link'=>'/management/rentals?customer='])?>
</section><?=view('includes/pages',compact('page','pages'))?></main>
