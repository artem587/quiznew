<section class="auth-shell"><section class="auth card">
<div><span class="eyebrow">РЕЄСТРАЦІЯ</span><h1>Створити акаунт</h1><p class="muted">Через Google ви оберете роль після підтвердження акаунта. Або зареєструйтеся за email нижче.</p></div>
<div class="qs-social-auth" aria-label="Реєстрація через соціальні мережі">
<a class="qs-social-button qs-social-google" href="<?=e(url('oauth-start/google'))?>"><span class="qs-social-google-mark" aria-hidden="true">G</span><span>Продовжити через Google</span></a>
</div><div class="qs-social-or"><span>або створити акаунт вручну</span></div>
<form method="post" class="form"><input type="hidden" name="csrf" value="<?=csrf()?>">
<label>Ім'я<input name="name" required></label><label>Email<input name="email" type="email" required></label>
<label>Тип облікового запису<select name="role" required><option value="student" selected>Учень</option><option value="teacher">Вчитель</option></select></label>
<label>Пароль<input name="password" type="password" minlength="6" required></label>
<button class="btn primary wide">Зареєструватися</button></form>
<div class="links"><a href="<?=url('login')?>">← Увійти</a></div>
</section></section>