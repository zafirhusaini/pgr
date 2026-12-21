<main class="page-wrap operations-page danger-page">
<header class="admin-heading"><div><span class="rental-eyebrow">SYSTEM ADMINISTRATION</span><h1>Danger Zone</h1><p>Manage permanent record removal and operational cleanup.</p></div></header>
<section class="panel danger-panel">
<form method="get" class="danger-search">
<div class="danger-field"><label for="danger-category">Data category</label><select id="danger-category" name="scope" class="form-select">
<?php foreach ($categories as $key=>$label): ?><option value="<?=esc($key)?>" <?=$scope===$key?'selected':''?>><?=esc($label)?></option><?php endforeach ?>
</select></div>
<div class="danger-field"><label for="danger-eligibility">Deletion eligibility</label><select class="form-select" id="danger-eligibility" name="eligibility"><?php foreach ([''=>'All records','eligible'=>'Eligible','protected'=>'Protected'] as $value=>$label): ?><option value="<?=esc($value)?>" <?=$eligibility===$value?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select></div><div class="danger-field danger-query"><label for="danger-search">Search records</label><input id="danger-search" class="form-control" name="q" maxlength="150" placeholder="Search records" value="<?=esc($q)?>"></div><button class="btn btn-outline-green">Search</button>
</form>
<div class="dz-summary"><div><small>Total records</small><strong><?=number_format($total)?></strong></div><div><small>Eligible for deletion</small><strong><?=number_format($eligibleCount)?></strong></div><div><small>Protected records</small><strong><?=number_format($total-$eligibleCount)?></strong></div></div>
<form method="post" action="/management/danger-zone/preview" id="danger-selection">
<?=csrf_field()?><input type="hidden" name="scope" value="<?=esc($scope)?>">
<div class="danger-toolbar"><span><?=intval($count)?> of <?=intval($total)?> records · <span id="danger-count" aria-live="polite">0 selected</span></span><div class="danger-buttons"><button type="button" class="btn btn-outline-green" id="danger-clear" disabled>Clear selection</button><button class="btn btn-danger" id="danger-review" name="mode" value="selected" type="submit" disabled>Delete Selected</button></div></div>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th><input type="checkbox" id="danger-all" aria-label="Select all eligible records across filtered pages" title="Select all eligible records across filtered pages"></th><?=sortableHeading("Record","label")?><?=sortableHeading("Details","detail")?><th scope="col">Eligibility</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><input type="checkbox" name="selected[]" <?=$row['eligible']?'':'disabled'?> value="<?=esc($row['id'])?>" aria-label="Select <?=esc($row['label'])?>"></td><td><?=esc($row['label'])?></td><td><?=esc($row['detail'])?></td><td><?php if ($row['eligible']): ?><span class="dz-eligible">Eligible</span><?php else: ?><span class="dz-protected">Protected</span><small class="d-block muted"><?=esc($row['reason'])?></small><?php endif ?></td></tr><?php endforeach ?>
<?php if (!$rows): ?><tr><td colspan="4" class="text-center muted py-4">No records found.</td></tr><?php endif ?>
</tbody></table></div></form>
<?=view('includes/pages',['pages'=>max(1,(int)ceil($count/25)),'page'=>$page,'count'=>$count])?>
</section>
<section class="panel danger-panel mt-3" aria-labelledby="deletion-policy">
<h2 id="deletion-policy" class="h5">Deletion policy</h2>
<p class="muted mb-2">Permanent deletion is intended for controlled maintenance, not routine rental operations.</p>
<ul class="mb-0">
<li>Collected equipment must be returned and inspected before linked records can be deleted.</li>
<li>Simulated payment cleanup requires an explicitly enabled maintenance policy. Non-simulated payment records remain protected.</li>
<li>Delete completed bookings with their payment history rather than removing their payments separately.</li>
<li>When simulated-record maintenance is disabled, only cancelled bookings without protected dependencies can be removed; stock adjustment history and full reset are protected.</li>
</ul>
</section>
<section class="panel danger-panel dz-maintenance"><h2 class="h5">Bulk maintenance</h2>
<?php foreach (['clear'=>['Delete all eligible records','Remove eligible records in this category, regardless of search filters.'],'history'=>['Clear operational history','Remove bookings and linked simulated payments; keep equipment, hikers and stock adjustments. All collected rentals must be returned first.'],'reset'=>['Reset all data','Remove operational history, equipment and hikers. Administrator accounts remain.']] as $mode=>[$label,$description]): ?>
<form class="dz-maintenance-row" method="post" action="/management/danger-zone/preview"><?=csrf_field()?><input type="hidden" name="scope" value="<?=esc($scope)?>"><div><strong><?=esc($label)?></strong><p class="muted mb-0"><?=esc($description)?></p></div><button class="btn btn-outline-danger" name="mode" value="<?=esc($mode)?>" <?=($mode==='clear'&&!$eligibleCount || $mode!=='clear'&&!\App\Controllers\DangerZone::maintenanceEnabled())?'disabled':''?>>Review <?= $mode==='reset'?'reset':'deletion' ?></button></form>
<?php endforeach ?><small class="muted">Back up the database before bulk maintenance. All deletions require administrator verification and are audited.</small></section>
<?php if ($review): ?>
<dialog id="danger-confirm" class="danger-dialog" aria-labelledby="danger-title"><form method="post" action="/management/danger-zone/delete">
<?=csrf_field()?><input type="hidden" name="token" value="<?=esc($review['token'])?>">
<h2 id="danger-title"><?=esc(match($review['mode']??'selected'){'clear'=>'Confirm eligible record deletion','history'=>'Confirm operational history cleanup','reset'=>'Confirm full reset',default=>'Confirm selected deletion'})?></h2><?php if (($review['mode']??'selected')==='selected'): ?><p><?=count($review['ids'])?> selected records, including linked dependencies where applicable.</p><?php endif ?><p><?=array_sum(array_map('count',$review['plan']))?> database records will be permanently removed.</p>
<ul><?php foreach ($review['plan'] as $table=>$ids): ?><li><?=esc(ucwords(str_replace('_',' ',$table)))?>: <?=count($ids)?></li><?php endforeach ?></ul>
<p class="muted"><?=esc(match($review['scope']){'reset'=>'All operational data will be removed, including equipment and hikers. Available only when simulated-record maintenance is enabled and after all collected rentals are returned. Administrator accounts, configuration and deletion audit logs remain.','history'=>'Bookings and linked simulated payments and refunds will be removed. Equipment, hikers and stock adjustment history remain.','equipment'=>'Only equipment without linked rental or adjustment history may be deleted.','hikers'=>'Only hikers without linked history may be deleted.','collections','returns','inspections','lines'=>'Entire associated bookings and all their rental lines will be removed.','payments'=>'Related refunds will also be removed. Bookings remain, and their payment status may become unpaid.','adjustments'=>'Adjustment history will be removed; current stock quantities remain unchanged.',default=>'Associated rental lines, simulated payments and refunds will also be removed.'})?></p>
<?php if (isset($review['plan']['rentals'])): ?><p class="muted">Uncollected reservations will be released. Collected rentals must be returned first. Retained stock damage and hold quantities remain unchanged.</p><?php endif ?>
<p class="muted">This cannot be undone. Confirmation expires in five minutes.</p>
<label>Administrator password<input class="form-control" type="password" name="password" autocomplete="current-password" maxlength="72" required></label>
<label>Type DELETE to confirm<input class="form-control" name="confirm" autocomplete="off" pattern="DELETE" required></label>
<div class="danger-dialog-actions"><a id="danger-cancel" class="btn btn-outline-green" href="<?=esc(base_url('management/danger-zone').'?'.http_build_query(['dismiss'=>'1','scope'=>$scope]))?>">Cancel</a><button class="btn btn-danger">Permanently delete</button></div>
</form></dialog>
<?php endif ?>
<style>
.danger-page .dz-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:16px 0}
.danger-page .dz-summary>div{background:#f5f7f3;border:1px solid #dce2d9;border-radius:9px;padding:12px 16px;display:grid;gap:4px}
.danger-page .dz-summary strong{font-size:1.6rem;color:#153c2e;font-variant-numeric:tabular-nums}
.danger-page .dz-eligible{color:#245b40;font-weight:600}.danger-page .dz-protected{color:#52685b;font-weight:600}
.danger-page .dz-maintenance{margin-top:16px}.danger-page .dz-maintenance-row{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:16px 0;border-top:1px solid #dce2d9}.danger-page .dz-maintenance-row button{flex-shrink:0}
@media(max-width:600px){.danger-page .dz-summary{gap:6px}.danger-page .dz-summary>div{padding:8px}.danger-page .dz-maintenance-row{align-items:flex-start;flex-direction:column}}
</style></main>
<script>
(()=>{
const form=document.getElementById('danger-selection'),all=document.getElementById('danger-all'),boxes=[...form.querySelectorAll('[name="selected[]"]:not(:disabled)')],button=document.getElementById('danger-review'),clear=document.getElementById('danger-clear'),category=document.getElementById('danger-category');
const key='peakgear:danger:selection',scope=form.elements.scope.value;
const eligibleIds=<?=json_encode($eligibleIds??[],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>,eligibleSet=new Set(eligibleIds);
const filter=<?=json_encode([$q,$eligibility],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>.join('\u001f');
let selected=new Set();
try {
 const saved=JSON.parse(sessionStorage.getItem(key)||'null');
 if(saved?.scope===scope && saved.filter===filter && Array.isArray(saved.ids)) selected=new Set(saved.ids.filter(id=>typeof id==='string' && eligibleSet.has(id)));
}catch(e){}
function persist(){try{sessionStorage.setItem(key,JSON.stringify({scope,filter,ids:[...selected]}))}catch(e){}}
function update(){
 form.querySelectorAll('[name="selected[]"]:disabled').forEach(x=>selected.delete(x.value));
 boxes.forEach(x=>x.checked=selected.has(x.value));
 const matching=eligibleIds.filter(id=>selected.has(id)).length;
 document.getElementById('danger-count').textContent=selected.size+' selected across pages';
 button.disabled=!selected.size||selected.size>500;clear.disabled=!selected.size;
 all.disabled=!eligibleIds.length||eligibleIds.length>500;all.checked=!!eligibleIds.length&&matching===eligibleIds.length;all.indeterminate=matching>0&&matching<eligibleIds.length;all.title=eligibleIds.length>500?'Narrow filters to 500 eligible records or fewer.':'Select all eligible records across filtered pages';
 persist();
}
all.addEventListener('change',()=>{if(all.checked){selected=new Set(eligibleIds)}else{selected.clear()}update()});
boxes.forEach(x=>x.addEventListener('change',()=>{x.checked?selected.add(x.value):selected.delete(x.value);update()}));
clear.addEventListener('click',()=>{selected.clear();update()});
category.addEventListener('change',()=>{selected.clear();persist();document.getElementById('danger-search').value='';category.form.submit()});
form.addEventListener('submit',event=>{
 if(event.submitter?.value!=='selected')return;
 if(!selected.size||selected.size>500){event.preventDefault();return}
 form.querySelectorAll('[name="selected[]"]').forEach(x=>x.disabled=true);
 for(const id of selected){const input=document.createElement('input');input.type='hidden';input.name='selected[]';input.value=id;form.append(input)}
});
const dialog=document.getElementById('danger-confirm');
if(dialog){
 dialog.querySelector('form').addEventListener('submit',()=>{try{sessionStorage.removeItem(key)}catch(e){}});
 dialog.addEventListener('cancel',event=>{event.preventDefault();window.location.assign(document.getElementById('danger-cancel').href)});
 dialog.showModal();
}
update();
window.addEventListener('pageshow',event=>{if(event.persisted)location.reload()});
})();
</script>
