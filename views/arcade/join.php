<div class="live-join-page arcade-public-join-page">
  <div class="live-join-card card arcade-public-join-card">
    <?php $joinTpl=preg_replace('/[^a-z0-9_-]/i','',(string)($match['template_key']??'')); ?>
    <?php if($joinTpl!==''): ?><div class="arcade-join-cover"><img src="<?=e(base_url().'/public/images/arcade/'.rawurlencode($joinTpl).'.jpg')?>" alt="" loading="eager"></div><?php endif; ?>
    <div class="live-logo">🏁 <b>QuizSpace Arcade</b></div>
    <span class="eyebrow">ПРИСОЕДИНЕНИЕ К СОРЕВНОВАНИЮ</span>
    <h1><?=e($match['quiz_title']??'Игра QuizSpace')?></h1>
    <div class="live-pin big"><?=e($match['match_code'])?></div>
    <p class="muted">Введите имя и выберите аватар. Аккаунт, пароль и регистрация не нужны.</p>
    <?php if($joinError!==''): ?>
      <div class="flash arcade-join-error"><?=e($joinError)?></div>
      <p class="muted">Попросите организатора создать новую комнату и отправить новый QR-код.</p>
    <?php else: ?>
      <form method="post" action="<?=url('arcade-enter/'.$courseId.'/'.$code)?>">
        <input type="hidden" name="csrf" value="<?=csrf()?>">
        <label>Ваше имя
          <input name="nickname" maxlength="30" required autofocus autocomplete="nickname" placeholder="Например, Артем">
        </label>
        <div class="avatar-picker">
          <b>Выберите аватар</b>
          <div>
            <?php foreach(['🦊','🐼','🐸','🐱','🐯','🦄','🐙','🐨','🐵','🦁','🐧','🐲'] as $i=>$avatar): ?>
              <label class="avatar-option">
                <input type="radio" name="avatar" value="<?=e($avatar)?>" <?=$i===0?'checked':''?> required>
                <span><?=$avatar?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <button class="btn primary live-join-btn" type="submit">🚀 Войти в игру</button>
      </form>
      <p class="muted arcade-join-counter">Уже подключилось: <?=max(0,(int)$playerCount)?> участников. Учитель запустит игру после подключения.</p>
    <?php endif; ?>
  </div>
</div>
