<?php
$definitions = [
 'fullname'=>['Full name','text','name'], 'email'=>['Email address','email','email'],
 'phone'=>['Phone number','tel','tel'], 'emergency'=>['Emergency contact number','tel','off'],
 'current'=>['Current password','password','current-password'],
 'password'=>[$login?'Password':'New password','password',$login?'current-password':'new-password'],
 'confirm'=>['Confirm password','password','new-password'],
];
$errors=session()->getFlashdata('errors')??[];
foreach ($fields as $key):
    [$label,$type,$autocomplete]=$definitions[$key];
?>
<div>
<label for="<?=$key?>"><?=$label?></label>
<div class="input-group">
<input class="form-control" id="<?=$key?>" name="<?=$key?>" type="<?=$type?>" autocomplete="<?=$autocomplete?>" required
<?php if ($type!=='password'): ?>value="<?=esc($values[$key]??'')?>"<?php elseif ($autocomplete==='new-password'): ?>minlength="8" maxlength="72"<?php endif ?>
<?=isset($errors[$key])?'aria-invalid="true" aria-describedby="err-'.$key.'"':''?>>
<?php if ($type==='password'): ?><button type="button" class="btn btn-outline-secondary" data-show="<?=$key?>" aria-controls="<?=$key?>">Show</button><?php endif ?>
</div>
<?php if (isset($errors[$key])): ?><small class="text-danger" id="err-<?=$key?>"><?=esc($errors[$key])?></small><?php endif ?>
</div>
<?php endforeach ?>
