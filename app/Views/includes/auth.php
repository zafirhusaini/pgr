<main class="wrap split my-5 auth">
<img src="/assets/images/camp.webp" alt="View through a tent door" class="feature">
<section><span class="eyebrow">PeakGear Rent</span>
<h1><?=$login?'Welcome back':'Create your account'?></h1>
<form method="post" class="fields">
<?=csrf_field()?>
<?=view('includes/fields',['login'=>$login,'fields'=>$login?['email','password']:['fullname','email','phone','emergency','password','confirm']])?>
<?php if (!$login): ?><small>Use at least 8 characters and no more than 72 bytes.</small><?php endif ?>
<button class="btn btn-green"><?=$login?'Sign in':'Create account'?></button>
</form>
<p class="mt-3"><?=$login?'New here? <a href="/register">Create an account</a>':'Already registered? <a href="/login">Log in</a>'?></p></section>
</main>
