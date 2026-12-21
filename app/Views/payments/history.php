<?php
use App\Models\PaymentModel;
$path = $admin?'/management/payments':'/payments';
$headings = ['Transaction','Booking',...($admin?['Hiker']:[]),'Amount','Method','Paid on','Status','Actions'];
?>
<main class="page-wrap payment-page <?=$admin?'operations-page admin-payment-history':'rental-flow bookings-page hiker-payment-history'?>">
<?php if ($admin): ?>
<header class="admin-heading"><h1>Payments</h1>
<a class="btn btn-outline-green" href="/management/payments/pdf?<?=esc(http_build_query($params))?>"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Export PDF</a></header>
<?php else: ?>
<a class="page-back" href="/bookings">← My bookings</a>
<header class="review-heading history-heading"><h1>Payment history</h1><p>Track your rental payments and download your receipts.</p></header>
<?php endif ?>
<form class="filters payment-filters <?=$admin?'':'panel'?>" data-manual-filters method="get" action="<?=$path?>">
<label>Search<input type="search" name="q" maxlength="150" class="form-control" placeholder="<?=$admin?'Reference or hiker':'Transaction or booking'?>" value="<?=esc($params['q'])?>"></label>
<label>Payment status<select class="form-select" name="status"><option value="">All statuses</option>
<?php foreach (PaymentModel::STATUSES as $value=>$label): ?><option value="<?=$value?>" <?=$value===$params['status']?'selected':''?>><?=$label?></option><?php endforeach ?>
<?php if ($admin): ?><option value="refund_due" <?=$params['status']==='refund_due'?'selected':''?>>Refund due</option><?php endif ?>
</select></label>
<div class="d-flex gap-2"><button type="submit" class="btn btn-green">Apply filters</button><a class="btn btn-outline-green" href="<?=$path?>">Reset</a></div>
</form>
<section class="panel admin-results">
<h2 class="h5">Transactions <span class="history-count">(<?=intval($count)?>)</span></h2>
<?php if (!$rows): ?><p class="muted">No transactions found. Payments will appear here after checkout starts.</p>
<?php else: ?>
<div class="table-responsive" role="region" aria-label="Transactions" tabindex="0">
<table class="table align-middle payment-table">
<thead><tr><?php foreach ($headings as $label): ?><?php $key=['Transaction'=>'transaction_reference','Booking'=>'rental_code','Hiker'=>'hiker','Amount'=>'amount','Method'=>'payment_method','Paid on'=>'paid_at','Status'=>'status'][$label]??null; ?><?php if($key): ?><?=sortableHeading($label,$key)?><?php else: ?><th scope="col"><?=esc($label)?></th><?php endif ?><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($rows as $p): $url=$path.'/'.intval($p['id']); ?>
<tr>
<td data-label="Transaction"><a href="<?=$url?>" title="<?=esc($p['transaction_reference'],'attr')?>" aria-label="Transaction <?=esc($p['transaction_reference'],'attr')?>"><?=esc((strlen($p['transaction_reference'])>19?substr($p['transaction_reference'],0,10).'…'.substr($p['transaction_reference'],-6):$p['transaction_reference']))?></a></td>
<td data-label="Booking"><a href="<?=$admin?'/management/rentals/':'/bookings/'?><?=intval($p['rental_id'])?>" title="<?=esc($p['rental_code'],'attr')?>" aria-label="Booking <?=esc($p['rental_code'],'attr')?>"><?=esc((strlen($p['rental_code'])>19?substr($p['rental_code'],0,10).'…'.substr($p['rental_code'],-6):$p['rental_code']))?></a></td>
<?php if ($admin): ?><td data-label="Hiker"><?=esc($p['hiker'])?></td><?php endif ?>
<td data-label="Amount"><strong><?=rm_currency($p['amount'])?></strong></td>
<td data-label="Method"><?=esc(($p['provider']??'')==='simulated'?'Simulated payment':PaymentModel::METHODS[$p['payment_method']])?></td>
<td data-label="Paid on"><?php if ($admin && $p['paid_at']): ?><time datetime="<?=esc(date('c',strtotime($p['paid_at'])),'attr')?>"><?=date('j M Y',strtotime($p['paid_at']))?><small class="payment-time"><?=date('g:i A',strtotime($p['paid_at']))?></small></time><?php else: ?><?=$p['paid_at']?date('j M Y, g:i A',strtotime($p['paid_at'])):'—'?><?php endif ?></td>
<td data-label="Status"><div><?=view('payments/badge',['status'=>$p['status'],'mode'=>$p['environment']])?>
<?php if ($p['status']==='paid' && $p['rental_status']==='cancelled'): ?><small class="d-block">Refund <?=esc($p['refund_status']??'due')?></small><?php endif ?></div></td>
<td data-label="Actions"><div class="d-flex gap-2 flex-wrap"><a class="btn btn-sm btn-outline-green" href="<?=$url?>">Details</a>
<?php if ($p['paid_at']): ?><a class="btn btn-sm btn-outline-green" href="<?=$url?>/receipt" aria-label="Receipt PDF for <?=esc($p['transaction_reference'])?>"><i class="bi bi-download" aria-hidden="true"></i> Receipt</a><?php endif ?></div></td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
</section>
<?=view('includes/pages',compact('page','pages'))?>

<?php if (!$admin): ?>
<style>
.hiker-payment-history .history-heading{margin:16px 0 24px}.hiker-payment-history .history-heading p{color:var(--muted);margin:8px 0 0}.hiker-payment-history .payment-filters{padding:16px 20px;gap:12px}.hiker-payment-history .payment-filters :is(input,select,.btn){min-height:44px}.hiker-payment-history .admin-results{padding:20px}.hiker-payment-history .history-count{color:var(--muted);font-weight:400}.hiker-payment-history .payment-table{table-layout:auto;min-width:0;margin-bottom:0}.hiker-payment-history .payment-table :is(th,td){padding:14px 10px;font-size:.85rem}.hiker-payment-history .payment-table thead th{background:#f1f4ee;color:#52665a;font-weight:600;white-space:nowrap}.hiker-payment-history .payment-table td:nth-child(-n+2) a{word-break:normal;overflow-wrap:normal;white-space:nowrap}.hiker-payment-history .payment-table td:nth-child(3){white-space:nowrap;font-variant-numeric:tabular-nums}.hiker-payment-history .payment-table td:last-child,.hiker-payment-history .payment-table th:last-child{width:1%;white-space:nowrap}.hiker-payment-history .payment-table td:last-child>div{flex-wrap:nowrap!important;align-items:center}.hiker-payment-history .payment-table .btn{min-height:36px;padding:7px 10px;font-size:.8rem;white-space:nowrap}.hiker-payment-history .payment-table tbody tr:last-child td{border-bottom:0}
@media(max-width:1050px){.hiker-payment-history .payment-table,.hiker-payment-history .payment-table tbody,.hiker-payment-history .payment-table tr{display:block;width:100%}.hiker-payment-history .payment-table thead{position:absolute;clip-path:inset(50%);height:1px;width:1px;overflow:hidden}.hiker-payment-history .payment-table tr{padding:14px 0;border-top:1px solid var(--line)}.hiker-payment-history .payment-table tr td{display:grid;grid-template-columns:110px minmax(0,1fr);gap:10px;width:100%;padding:6px 0;border:0;white-space:normal}.hiker-payment-history .payment-table td::before{content:attr(data-label);color:#52665a;font-weight:600}.hiker-payment-history .payment-table tr td:last-child{width:100%}.hiker-payment-history .payment-table td:last-child>div{flex-wrap:wrap!important}}
</style>
<?php endif ?>
<?php if ($admin): ?>
<style>
.admin-payment-history .payment-filters{padding:16px 20px;gap:12px}
.admin-payment-history .payment-filters :is(input,select,.btn){min-height:44px}
.admin-payment-history .admin-results{padding:20px}
.admin-payment-history .history-count{font-weight:400;color:var(--muted)}
.admin-payment-history .payment-table{table-layout:auto;width:100%;min-width:960px;margin-bottom:0}
.admin-payment-history .payment-table th{white-space:nowrap;font-size:.72rem;letter-spacing:.035em}
.admin-payment-history .payment-table td{padding:12px 10px;font-size:.85rem;vertical-align:middle}
.admin-payment-history .payment-table td:nth-child(-n+2) a{white-space:nowrap;overflow-wrap:normal;word-break:normal;font-weight:600}
.admin-payment-history .payment-table td[data-label="Amount"],.admin-payment-history .payment-table .payment-amount-heading{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
.admin-payment-history .payment-table time{white-space:nowrap;font-variant-numeric:tabular-nums}
.admin-payment-history .payment-time{display:block;color:var(--muted);margin-top:3px}
.admin-payment-history .payment-table td:last-child{width:1%;white-space:nowrap}
.admin-payment-history .payment-table td:last-child>div{flex-wrap:nowrap!important;align-items:center}
.admin-payment-history .payment-table .btn{min-height:36px;padding:7px 10px;font-size:.8rem;white-space:nowrap}
.admin-payment-history .payment-table tbody tr:hover{background:#f3f6f1}
.admin-payment-history .payment-table a:focus-visible{outline:2px solid #245b40;outline-offset:3px}
</style>
<?php endif ?>
</main>
