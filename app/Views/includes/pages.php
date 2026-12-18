<?php if ($pages > 1): ?>
<nav aria-label="Result pages" class="d-flex align-items-center justify-content-center gap-3 mt-4">
<?php foreach ([$page-1=>'Previous', $page+1=>'Next'] as $number=>$label): ?>
<?php if ($label==='Next'): ?><span>Page <?=$page?> of <?=$pages?></span><?php endif ?>
<?php if ($number>=1 && $number<=$pages): ?>
<a class="btn btn-outline-green" href="?<?=esc(http_build_query(['page'=>$number]+service('request')->getGet()))?>"><?=$label?></a>
<?php endif; endforeach ?>
</nav>
<?php endif ?>
