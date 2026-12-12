<section class="auth-shell">
  <section class="auth card qs-oauth-finish-card">
    <div><span class="eyebrow">ПІДТВЕРДЖЕННЯ ОБЛІКОВОГО ЗАПИСУ</span><h1>Email вже використовується</h1><p class="muted">Адреса <?=e($oauthProfile['email']??'')?> вже зареєстрована в QuizSpace. Увійдіть за поточним паролем, щоб безпечно прив’язати <?=e(($oauthProfile['provider']??'')==='google'?'Google':'Facebook')?>. Ваша чинна роль і результати збережуться.</p></div>
    <form method="post" class="form"><input type="hidden" name="csrf" value="<?=csrf()?>">
      <label>Пароль існуючого акаунта<input type="password" name="password" autocomplete="current-password" required></label>
      <button class="btn primary wide" type="submit">Підтвердити та прив’язати</button>
    </form>
    <div class="links"><a href="<?=e(url('login'))?>">← Повернутися до входу</a></div>
  </section>
</section>
