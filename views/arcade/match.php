<?php
$matchId=(int)$match['id'];
$courseId=(int)$match['course_id'];
$template=arcade_template_catalog()[$match['template_key']]??['title'=>'Соревнование','emoji'=>'🏁','description'=>'Игроки соревнуются на одинаковых вопросах.'];
$joinUrl=url('arcade-enter/'.$courseId.'/'.$match['match_code']);
$qrImageUrl='https://quickchart.io/qr?size=300&margin=2&text='.rawurlencode($joinUrl);
?>
<div class="page-head arcade-game-head arcade-game-hero arcade-game-hero--<?=e($match['template_key'])?>">
  <div>
    <?php if($me): ?><a class="back" href="<?=url('arcade-library/'.$courseId)?>">← Все игровые шаблоны</a><?php else: ?><a class="back" href="<?=url('home')?>">← На главную</a><?php endif; ?>
    <span class="eyebrow">QUIZSPACE ARCADE · МУЛЬТИПЛЕЕР</span>
    <h1><?=e($template['emoji'])?> <?=e($template['title'])?></h1>
    <p class="muted"><?=e($quizTitle)?> · режим для одного или множества участников</p>
  </div>
  <div class="arcade-game-hero-art" aria-hidden="true">
    <img src="<?=e(base_url().'/public/images/arcade/'.rawurlencode((string)($match['template_key']??'race')).'.jpg')?>" alt="" loading="eager">
    <span class="arcade-game-hero-badge"><?=e($template['emoji'])?></span>
  </div>
</div>

<div id="arcadeDuel" class="arcade-page arcade-duel arcade-page--<?=e($match['template_key'])?>"
     data-match-id="<?=$matchId?>"
     data-state-url="<?=e(url('arcade-state/'.$matchId))?>"
     data-answer-url="<?=e(url('arcade-answer/'.$matchId))?>"
     data-next-url="<?=e(url('arcade-next/'.$matchId))?>"
     data-join-url="<?=e($joinUrl)?>"
     data-csrf="<?=e(csrf())?>"
     data-template="<?=e($match['template_key'])?>"
     data-is-player="<?=$isPlayer?'1':'0'?>" data-can-launch="<?=!empty($canLaunch)?'1':'0'?>">
  <section class="card arcade-lobby" id="arcadeLobby">
    <span class="eyebrow">КОД ПОДКЛЮЧЕНИЯ</span>
    <div class="arcade-share-code" id="arcadeShareCode"><?=e($match['match_code'])?></div>
    <p class="muted">Ученики подключаются по QR-коду, ссылке или PIN. Игра начнётся, когда учитель нажмёт кнопку запуска. Можно играть одному или целым классом; только при одном участнике появится ИИ-призрак.</p>
    <div class="arcade-invite-grid">
      <div class="arcade-qr-card">
        <img class="arcade-join-qr" src="<?=e($qrImageUrl)?>" alt="QR-код для подключения ко встрече QuizSpace Arcade" width="220" height="220" loading="eager">
        <b>Сканируйте камерой телефона</b>
        <small class="muted">QR-код откроет вход в матч</small>
      </div>
      <div class="arcade-invite-details">
        <span class="eyebrow">ПРЯМАЯ ССЫЛКА</span>
        <a class="arcade-invite-url" href="<?=e($joinUrl)?>"><?=e($joinUrl)?></a>
        <div class="arcade-lobby-actions">
          <button type="button" class="btn primary" id="arcadeCopyLink">Скопировать ссылку</button>
          <button type="button" class="btn ghost" id="arcadeCopyCode">Скопировать PIN</button>
          <?php if($me): ?><a class="btn ghost" href="<?=url('arcade-library/'.$courseId)?>">Вернуться в каталог</a><?php else: ?><a class="btn ghost" href="<?=url('home')?>">На главную</a><?php endif; ?>
        </div>
        <p class="muted arcade-qr-hint">Если QR не сканируется, откройте прямую ссылку или передайте PIN <b><?=e($match['match_code'])?></b>. Для подключения не нужны аккаунт, регистрация или доступ к курсу — только имя и аватар.</p>
      </div>
    </div>
    <div class="arcade-player-waiting" id="arcadeLobbyPlayers">Ожидаем подключения игроков…</div>
    <?php if(!empty($canLaunch) && ($match['status']??'')==='waiting'): ?>
      <form method="post" action="<?=url('arcade-launch/'.$matchId)?>" class="arcade-launch-form" id="arcadeLaunchForm">
        <input type="hidden" name="csrf" value="<?=csrf()?>">
        <button class="btn primary wide" id="arcadeLaunchButton" type="submit" disabled>▶ Начать игру (ожидаем игрока)</button>
      </form>
    <?php endif; ?>
  </section>

  <div class="arcade-duel-live" id="arcadeLive" hidden>
    <section class="card arcade-arena arcade-duel-arena arcade-arena--<?=e($match['template_key'])?>">
      <?php if($match['template_key']==='mole'): ?>
        <div class="arcade-mole-arena" id="arcadeMoleArena">
          <header class="arcade-mole-topbar">
            <div>
              <span class="eyebrow">QUIZSPACE ARCADE · WHACK THE MOLE</span>
              <h2>🐾 Ударь крота</h2>
              <p class="muted">Найди животное с правильным ответом. Не все лунки заняты!</p>
            </div>
            <strong class="arcade-mole-round" id="arcadeRoundStatus">Раунд 1</strong>
          </header>

          <section class="arcade-mole-hud" aria-label="Статистика игры">
            <div><span>Вопрос</span><strong id="arcadeQuestionCount">1 / 1</strong></div>
            <div><span>Время</span><strong><b id="arcadeTimer">20</b> сек.</strong></div>
            <div><span>Верно</span><strong id="arcadeMyCorrect">0</strong></div>
            <div><span>Ошибки</span><strong id="arcadeMyWrong">0</strong></div>
            <div><span>Пропуски</span><strong id="arcadeMyMissed">0</strong></div>
          </section>
          <div class="arcade-timer-track arcade-mole-timer"><div id="arcadeTimerFill"></div></div>
          <?php if(!empty($canLaunch)): ?>
            <section class="arcade-mole-teacher-controls" id="arcadeMoleTeacherControls" aria-label="Управление вопросами учителем">
              <div class="arcade-mole-teacher-copy">
                <strong>Управление учителя</strong>
                <span id="arcadeMoleTeacherStatus" aria-live="polite">Вопрос будет активен до команды учителя или завершения времени.</span>
              </div>
              <button type="button" class="btn primary" id="arcadeMoleNextButton">Следующий вопрос →</button>
            </section>
          <?php endif; ?>

          <section class="arcade-mole-question" aria-live="polite">
            <div class="arcade-mole-question-label">ТВОЁ ЗАДАНИЕ</div>
            <div class="arcade-question-prompt">
              <img id="arcadeQuestionImage" class="qa-question-image" alt="" hidden>
              <h2 id="arcadeQuestionPrompt">Подключаем матч…</h2>
            </div>
            <p class="arcade-mole-instruction" id="arcadeMoleInstruction">Нажмите на животное с правильным вариантом ответа.</p>
          </section>

          <div class="arcade-mole-board" id="arcadeMoleBoard" role="group" aria-label="Игровое поле: девять лунок, часть из них пустая"></div>
          <div class="arcade-duel-feedback arcade-mole-feedback" id="arcadeDuelFeedback" aria-live="polite">Животные скоро появятся…</div>

          <section class="arcade-mole-players">
            <div class="arcade-mole-players-heading">
              <strong>Участники охоты</strong>
              <span id="arcadeOpponentState">Ожидаем ответы участников…</span>
            </div>
            <div class="arcade-duel-lanes arcade-player-standings arcade-mole-standings" id="arcadePlayerLanes" data-template="mole" aria-label="Участники матча"></div>
          </section>
          <div class="arcade-choice-grid" id="arcadeAnswerChoices" hidden></div>
          <span id="arcadeMyFast" hidden>0</span>
        </div>
      <?php else: ?>
      <div class="arcade-three-world arcade-game-world arcade-game-world--<?=e($match['template_key'])?>" id="arcadeThreeWorld" data-template="<?=e($match['template_key'])?>" aria-label="Игровое поле QuizSpace Arcade">
        <div class="arcade-world-title"><span id="arcadeArenaTitle"><?=e($template['emoji'].' '.$template['title'])?></span><span class="muted" id="arcadeRoundStatus">Раунд 1</span></div>
        <div class="arcade-three-fallback" aria-hidden="true" <?=($match['template_key']==='treasure')?'hidden':''?>>Подготавливаем игровое поле…</div>
        <?php if($match['template_key']==='treasure'): ?>
          <div class="arcade-treasure-board" id="arcadeTreasureBoard" aria-label="Карта острова с тропой к сокровищу">
            <svg viewBox="0 0 1000 560" role="img" aria-label="Карта острова: два путешественника идут по извилистой тропе к сундуку" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid meet">
              <defs>
                <linearGradient id="treasureSea" x2="0" y2="1"><stop stop-color="#69bed0"/><stop offset="1" stop-color="#287b9d"/></linearGradient>
                <linearGradient id="treasureLand" x2="0" y2="1"><stop stop-color="#f4e2a8"/><stop offset="1" stop-color="#c6a66c"/></linearGradient>
                <linearGradient id="treasureJungle" x2="0" y2="1"><stop stop-color="#85b96f"/><stop offset="1" stop-color="#3e8057"/></linearGradient>
                <filter id="treasureShadow" x="-30%" y="-30%" width="160%" height="160%"><feDropShadow dx="0" dy="5" stdDeviation="5" flood-color="#173b42" flood-opacity=".35"/></filter>
              </defs>
              <rect width="1000" height="560" fill="#e9dfc8"/>
              <image href="<?=e(base_url().'/public/images/arcade/treasure.jpg')?>" x="0" y="0" width="1000" height="560" preserveAspectRatio="xMidYMid slice"/>
              <path d="M122 390 C168 302 210 226 310 222 S440 300 515 352 S670 414 728 323 S804 190 875 178" fill="none" stroke="#8d673d" stroke-width="25" stroke-linecap="round" stroke-linejoin="round" opacity=".55"/>
              <path id="arcadeTreasureRoute" d="M122 390 C168 302 210 226 310 222 S440 300 515 352 S670 414 728 323 S804 190 875 178" fill="none" stroke="#fff0bd" stroke-width="12" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="5 17"/>
              <g transform="translate(108 390)" filter="url(#treasureShadow)"><circle r="31" fill="#2e6681" stroke="#f9e8b7" stroke-width="7"/><text y="10" text-anchor="middle" font-size="34">⚓</text><text x="0" y="58" text-anchor="middle" font-size="17" font-weight="900" fill="#214f4a">ЛАГЕРЬ</text></g>
              <g id="arcadeTreasureChest" transform="translate(875 178)" filter="url(#treasureShadow)"><ellipse cy="24" rx="47" ry="15" fill="#36583f" opacity=".35"/><rect x="-35" y="-4" width="70" height="48" rx="8" fill="#8d4e28" stroke="#f6c86a" stroke-width="6"/><path d="M-39-4Q-35-42 0-42T39-4Z" fill="#c47b32" stroke="#f6d17b" stroke-width="6"/><rect x="-7" y="2" width="14" height="22" rx="4" fill="#ffe18a"/><path d="M-12-40Q0-59 12-40" fill="none" stroke="#ffdf80" stroke-width="5"/></g>
              <g id="arcadeTreasureMarkers" aria-label="Путешественники на маршруте"></g>
            </svg>
            <div class="arcade-treasure-map-key"><b id="arcadeTreasurePlayerCount">0 в экспедиции</b><span><i class="map-key-player"></i> Участники</span><span><i class="map-key-route"></i> Тропа</span><span>🧰 Сундук</span></div>
          </div>
        <?php endif; ?>
        <?php if($match['template_key']==='bird'): ?>
          <div class="arcade-special-lives" id="arcadeLivesHud"><span>Жизни птицы</span><b id="arcadeLivesHearts">♥ ♥ ♥</b></div>
        <?php endif; ?>
        <?php if($match['template_key']==='bird'): ?><div class="arcade-bird-fallback" aria-hidden="true"><svg viewBox="0 0 1000 440" role="presentation"><defs><linearGradient id="birdSky" x2="0" y2="1"><stop stop-color="#77c9f3"/><stop offset="1" stop-color="#d9f3ff"/></linearGradient><linearGradient id="birdPipe" x2="0" y2="1"><stop stop-color="#8ee078"/><stop offset="1" stop-color="#2d9b56"/></linearGradient></defs><rect width="1000" height="440" fill="url(#birdSky)"/><path d="M0 360Q120 320 240 354T490 350T760 342T1000 357V440H0Z" fill="#78bd69"/><g fill="url(#birdPipe)" stroke="#217e49" stroke-width="8"><path d="M300 0H405V135H300Z M282 118H423V160H282Z M300 290H405V440H300Z M282 270H423V310H282Z"/><path d="M690 0H795V195H690Z M672 178H813V220H672Z M690 350H795V440H690Z M672 330H813V370H672Z"/></g><g transform="translate(155 220)"><ellipse cx="0" cy="0" rx="68" ry="49" fill="#ffce4f" stroke="#d28a27" stroke-width="8"/><path d="M-12 -2Q-55 -70 -83 -21Q-59 22 -12 15Z" fill="#eaa63d"/><circle cx="32" cy="-18" r="9" fill="#152238"/><path d="M54 -3 105 9 55 25Z" fill="#f28a37"/></g><text x="500" y="405" text-anchor="middle" fill="#214d38" font-size="25" font-weight="900">ПРАВИЛЬНЫЙ ОТВЕТ — ПТИЦА ЛЕТИТ ДАЛЬШЕ</text></svg></div><?php endif; ?>
        <section class="arcade-duel-hud arcade-game-hud">
          <div><span>Вопрос</span><strong id="arcadeQuestionCount">1 / 1</strong></div>
          <div><span>Время</span><strong><b id="arcadeTimer">20</b> сек.</strong></div>
          <div><span>Верно</span><strong id="arcadeMyCorrect">0</strong></div>
          <div><span>Быстро</span><strong id="arcadeMyFast">0</strong></div>
        </section>
        <div class="arcade-timer-track arcade-game-timer"><div id="arcadeTimerFill"></div></div>
        <div class="arcade-duel-lanes arcade-player-standings" id="arcadePlayerLanes" data-template="<?=e($match['template_key'])?>" aria-label="Участники матча"></div>
      </div>
      <?php if($match['template_key']!=='mole'): ?>
      <section class="arcade-game-question arcade-question-below-world" aria-label="Вопрос и варианты ответа под игровым полем">
        <div class="arcade-question-surface">
          <div class="arcade-question-topline">
            <span class="quiz-type-badge">ВОПРОС ИГРЫ</span>
            <span class="arcade-question-state" id="arcadeOpponentState">Ожидаем ответы участников…</span>
          </div>
          <div class="arcade-question-prompt">
            <img id="arcadeQuestionImage" class="qa-question-image" alt="" hidden>
            <h2 id="arcadeQuestionPrompt">Подключаем матч…</h2>
          </div>
          <div class="arcade-choice-grid" id="arcadeAnswerChoices"></div>
          <div class="arcade-duel-feedback" id="arcadeDuelFeedback" aria-live="polite">Выберите ответ под игровым полем.</div>
        </div>
      </section>
      <?php endif; ?>

      <?php endif; ?>
    </section>
  </div>

  <section class="card arcade-duel-finished" id="arcadeFinished" hidden>
    <div class="arcade-finish-emoji" id="arcadeFinishEmoji">🏆</div>
    <h2 id="arcadeFinishTitle">Матч завершён!</h2>
    <p id="arcadeFinishText" class="muted"></p>
    <div class="arcade-finish-scores" id="arcadeFinishScores"></div>
    <a class="btn primary wide" id="arcadeMyResult" href="#" hidden>Посмотреть мой результат</a>
    <?php if($me): ?><a class="btn ghost wide" href="<?=url('arcade-library/'.$courseId)?>">Вернуться в Arcade</a><?php else: ?><a class="btn ghost wide" href="<?=url('home')?>">На главную</a><?php endif; ?>
  </section>
  <p class="muted arcade-duel-footnote"><?=($match['template_key']==='mole')?'Ответы проверяются сервером. На поле девять лунок: животные появляются по одному примерно на 3 секунды, после попадания появляется следующее. Можно делать несколько попаданий за раунд в течение 20 секунд; затем раунд остаётся на экране до команды учителя «Следующий вопрос».':'Ответы проверяются сервером. Все подключившиеся участники получают одинаковые вопросы и время; при одиночной игре появляется ИИ-призрак.'?></p>
</div>
<script defer src="<?=e(base_url().'/public/js/arcade-multiplayer-1.js?v=33')?>"></script>
<?php if($match['template_key']!=='mole'): ?><script type="module" src="<?=e(base_url().'/public/js/arcade-three.js?v=27')?>"></script><?php endif; ?>
