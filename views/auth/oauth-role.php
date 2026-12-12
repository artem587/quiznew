<section class="auth-shell">
  <section class="auth card qs-oauth-finish-card">
    <div><span class="eyebrow">ЗАВЕРШЕННЯ РЕЄСТРАЦІЇ</span><h1>Ще один крок 👋</h1><p class="muted">Ви успішно підтвердили вхід через <?=e(($oauthProfile['provider']??'')==='google'?'Google':'Facebook')?>. Тепер оберіть роль облікового запису QuizSpace.</p></div>
    <div class="qs-oauth-identity"><span class="qs-oauth-avatar"><?=e(function_exists('mb_strtoupper')?mb_substr((string)($oauthProfile['name']??'U'),0,1,'UTF-8'):strtoupper(substr((string)($oauthProfile['name']??'U'),0,1)))?></span><span><strong><?=e($oauthProfile['name']??'Користувач')?></strong><small><?=e($oauthProfile['email']??'')?></small></span></div>
    <form method="post" class="form"><input type="hidden" name="csrf" value="<?=csrf()?>">
      <label for="oauth-role-choice">Тип облікового запису</label>
      <select id="oauth-role-choice" name="role" required><option value="" selected disabled>Оберіть роль</option><option value="student">Учень</option><option value="teacher">Вчитель</option></select>
      <p class="muted qs-oauth-role-note">Роль визначається лише зараз, після підтвердження соціального акаунта. Увійти як адміністратор через звичайну реєстрацію неможливо.</p>
      <button class="btn primary wide" type="submit">Завершити реєстрацію</button>
    </form>
    <div class="links"><a href="<?=e(url('login'))?>">Скасувати</a></div>
  </section>
</section>
