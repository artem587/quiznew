<div class="arcade-page arcade-page--<?=e($templateKey)?>" id="arcadeGame" data-template="<?=e($templateKey)?>" data-total="<?=count($items)?>" data-time-limit="15">
  <div class="arcade-game-hero">
    <div>
      <a class="back" href="<?=url('arcade-library/'.(int)$quiz['course_id'])?>">← Игровая библиотека</a>
      <span class="eyebrow">QUIZSPACE PLAYGROUND · <?=e((function_exists('mb_strtoupper')?mb_strtoupper($template['title'],'UTF-8'):strtoupper($template['title'])))?></span>
      <h1><?=e($template['emoji'])?> <?=e($quiz['title'])?></h1>
      <p><?=e($template['description'])?></p>
    </div>
    <div class="arcade-game-hero-art" aria-hidden="true">
      <img src="<?=e(base_url().'/public/images/arcade/'.rawurlencode((string)$templateKey).'.jpg')?>" alt="" loading="eager">
      <span class="arcade-game-hero-badge"><?=e($template['emoji'])?></span>
    </div>
  </div>

  <div class="arcade-hud">
    <div><span>Запитання</span><strong id="arcadeQuestionNumber">1 / <?=count($items)?></strong></div>
    <div><span>Время</span><strong><b id="arcadeTimer">15</b> сек.</strong></div>
    <div><span>Верных ответов</span><strong id="arcadeCorrectCount">0</strong></div>
    <div><span>Быстрые ответы</span><strong id="arcadeFastCount">0</strong></div>
  </div>
  <div class="arcade-timer-track"><div id="arcadeTimerFill"></div></div>

  <?php if($templateKey!=='mole'): ?>
  <section class="card arcade-arena arcade-arena--world arcade-arena--<?=e($templateKey)?>" aria-label="Игровое поле">
    <?php if($templateKey==='race'): ?>
      <div class="arcade-arena-title"><span>🏁 КОЛЬЦЕВАЯ ГОНКА</span><span class="muted">Два вида из кабины пилота</span></div>
      <div class="arcade-race-split-screen">
        <?php foreach([['player','Вы','#fa8157','arcadePlayerFill','arcadePlayerToken'],['rival','Соперник','#7899fa','arcadeRivalFill','arcadeRivalToken']] as $raceView): ?>
          <div class="arcade-race-cockpit arcade-race-cockpit--<?=$raceView[0]?>">
            <div class="arcade-race-screen-head"><b><?=e($raceView[1])?></b><span>КРУГ 01 · RING CIRCUIT</span></div>
            <div class="arcade-race-screen">
              <svg viewBox="0 0 620 270" role="img" aria-label="Перспективный вид гоночного кольца из кабины автомобиля" xmlns="http://www.w3.org/2000/svg">
                <defs><linearGradient id="raceSky<?=e($raceView[0])?>" x2="0" y2="1"><stop stop-color="#70b8e8"/><stop offset="1" stop-color="#d2e9f5"/></linearGradient><linearGradient id="raceRoad<?=e($raceView[0])?>" x2="0" y2="1"><stop stop-color="#59616e"/><stop offset="1" stop-color="#242b37"/></linearGradient></defs>
                <rect width="620" height="270" fill="url(#raceSky<?=e($raceView[0])?>)"/><circle cx="492" cy="49" r="24" fill="#fff1b9" opacity=".85"/>
                <path d="M0 139 90 83 157 120 235 67 323 124 394 78 490 131 558 89 620 127V182H0Z" fill="#738d89"/><path d="M0 158 105 119 174 147 281 101 379 153 470 113 620 160V196H0Z" fill="#4e7765"/>
                <path d="M0 185 Q150 160 230 177 Q315 198 390 165 Q490 126 620 152 L620 270H0Z" fill="#55745d"/>
                <path d="M0 218 Q122 182 240 194 Q339 211 415 177 Q514 142 620 170 L620 270H0Z" fill="#f1f0e9"/>
                <path d="M0 228 Q122 188 239 201 Q340 218 419 184 Q520 147 620 178 L620 270H0Z" fill="url(#raceRoad<?=e($raceView[0])?>)"/>
                <path d="M0 216 Q122 177 240 190 Q339 207 414 173 Q514 138 620 166" fill="none" stroke="#fff" stroke-width="5" stroke-dasharray="10 8" opacity=".9"/>
                <path d="M0 232 Q122 193 239 206 Q340 223 419 189 Q520 152 620 180" fill="none" stroke="#ef6268" stroke-width="6" stroke-dasharray="14 8"/>
                <path d="M310 212 310 270" stroke="#fff" stroke-width="4" stroke-dasharray="13 12" opacity=".8"/>
                <path d="M0 260 Q160 223 280 239 Q420 254 620 218V270H0Z" fill="#151b27"/><path d="M0 263 Q160 226 280 242 Q420 257 620 221" fill="none" stroke="#434d5d" stroke-width="5"/>
                <path d="M215 270 Q230 230 280 226 Q310 222 340 226 Q390 230 405 270" fill="#111827" stroke="#586476" stroke-width="5"/>
                <path d="M248 270 Q255 239 310 238 Q365 239 372 270" fill="none" stroke="#8896a9" stroke-width="7"/>
                <rect x="22" y="18" width="98" height="29" rx="8" fill="#101827" opacity=".82"/><text class="arcade-race-speed-txt" x="71" y="37" fill="#fff" text-anchor="middle" font-size="13" font-weight="800">184 KM/H</text>
                <rect x="498" y="18" width="100" height="29" rx="8" fill="#101827" opacity=".82"/><text x="548" y="37" fill="#34d399" text-anchor="middle" font-size="12" font-weight="800">DRS READY</text>
              </svg>
              <span class="arcade-race-speedline" aria-hidden="true"></span>
            </div>
            <div class="arcade-race-screen-foot"><span>ПРОГРЕСС КРУГА</span><b>0%</b></div>
            <div class="arcade-race-progress"><span class="arcade-track-fill <?=$raceView[0]==='rival'?'rival-fill':'player-fill'?>" id="<?=$raceView[3]?>"></span><i class="arcade-runner" id="<?=$raceView[4]?>"><?= $raceView[0]==='rival'?'🚙':'🏎️' ?></i></div>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="muted arcade-arena-caption">Правильный ответ — ускорение на гоночном кольце. Чем быстрее ответ, тем сильнее разгон.</p>
    <?php elseif($templateKey==='tug'): ?>
      <div class="arcade-arena-title"><span>🪢 СИЛОВОЕ ПЕРЕТЯГИВАНИЕ</span><span class="muted">Команда против команды</span></div>
      <div class="arcade-tug-scene">
        <div class="arcade-tug-team-label arcade-tug-team-label--blue">ВАША КОМАНДА <b id="arcadePlayerPower">0</b></div>
        <svg class="arcade-tug-athletes" viewBox="0 0 760 250" role="img" aria-label="Две команды спортсменов тянут общий канат в разные стороны" xmlns="http://www.w3.org/2000/svg">
          <defs><linearGradient id="tugGrass" x2="0" y2="1"><stop stop-color="#b7dfae"/><stop offset="1" stop-color="#6baf78"/></linearGradient></defs>
          <rect width="760" height="250" rx="18" fill="url(#tugGrass)"/><path d="M0 201 Q180 184 380 202T760 197V250H0Z" fill="#589463"/><path d="M0 218H760" stroke="#e6f3d9" stroke-width="3" stroke-dasharray="12 12" opacity=".55"/>
          <path d="M380 96V185" stroke="#fff6d3" stroke-width="4" stroke-dasharray="6 5"/>
          <g id="arcadeTugTeamsGroup">
            <path d="M90 129H670" stroke="#d7a45e" stroke-width="13" stroke-linecap="round"/><path d="M90 125H670" stroke="#f4d39c" stroke-width="4" stroke-linecap="round"/>
            <g fill="#3278cf" stroke="#1d4f91" stroke-width="4" stroke-linecap="round" stroke-linejoin="round">
              <g transform="translate(90 0) rotate(-12 70 135)"><circle cx="55" cy="73" r="19" fill="#f0c49f"/><path d="M37 67q18-25 37 0" fill="#27384f" stroke="none"/><path d="M54 94 63 151 32 171 8 151" fill="none" stroke-width="17"/><path d="M58 112 104 127 142 126" fill="none" stroke-width="13"/><path d="M41 165 22 215M58 160 78 212" fill="none" stroke-width="15"/></g>
              <g transform="translate(172 0) rotate(-9 70 135)"><circle cx="55" cy="73" r="19" fill="#dba77e"/><path d="M36 72q18-28 39-3" fill="#202d43" stroke="none"/><path d="M55 94 61 154 32 171 8 151" fill="none" stroke-width="17"/><path d="M59 112 105 127 142 126" fill="none" stroke-width="13"/><path d="M41 165 22 215M58 160 78 212" fill="none" stroke-width="15"/></g>
              <g transform="translate(252 0) rotate(-7 70 135)"><circle cx="55" cy="73" r="19" fill="#f0c49f"/><path d="M36 69q18-25 39-2" fill="#343044" stroke="none"/><path d="M55 94 61 154 32 171 8 151" fill="none" stroke-width="17"/><path d="M59 112 105 127 142 126" fill="none" stroke-width="13"/><path d="M41 165 22 215M58 160 78 212" fill="none" stroke-width="15"/></g>
            </g>
            <g fill="#db5361" stroke="#963344" stroke-width="4" stroke-linecap="round" stroke-linejoin="round">
              <g transform="translate(610 0) scale(-1 1) rotate(-12 70 135)"><circle cx="55" cy="73" r="19" fill="#f0c49f"/><path d="M36 69q18-25 39-2" fill="#51392e" stroke="none"/><path d="M55 94 61 154 32 171 8 151" fill="none" stroke-width="17"/><path d="M59 112 105 127 142 126" fill="none" stroke-width="13"/><path d="M41 165 22 215M58 160 78 212" fill="none" stroke-width="15"/></g>
              <g transform="translate(528 0) scale(-1 1) rotate(-9 70 135)"><circle cx="55" cy="73" r="19" fill="#dba77e"/><path d="M36 72q18-28 39-3" fill="#2a2634" stroke="none"/><path d="M55 94 61 154 32 171 8 151" fill="none" stroke-width="17"/><path d="M59 112 105 127 142 126" fill="none" stroke-width="13"/><path d="M41 165 22 215M58 160 78 212" fill="none" stroke-width="15"/></g>
              <g transform="translate(448 0) scale(-1 1) rotate(-7 70 135)"><circle cx="55" cy="73" r="19" fill="#f0c49f"/><path d="M36 69q18-25 39-2" fill="#353044" stroke="none"/><path d="M55 94 61 154 32 171 8 151" fill="none" stroke-width="17"/><path d="M59 112 105 127 142 126" fill="none" stroke-width="13"/><path d="M41 165 22 215M58 160 78 212" fill="none" stroke-width="15"/></g>
            </g>
            <path d="M380 108v42" stroke="#fff" stroke-width="4"/><path d="M380 108 363 117v-18z" fill="#ff5d8f"/>
          </g>
        </svg>
        <div class="arcade-tug-field"><div class="arcade-tug-mid"></div><div class="arcade-rope-marker" id="arcadeRopeMarker">🏳️</div></div>
        <div class="arcade-tug-team-label arcade-tug-team-label--red">СОПЕРНИК <b id="arcadeRivalPower">0</b></div>
      </div>
      <p class="muted arcade-arena-caption">Спортсмены синхронно тянут канат. Правильные ответы добавляют вашей команде силы.</p>
    <?php elseif($templateKey==='rocket'): ?>
      <div class="arcade-arena-title"><span>🚀 КОСМИЧЕСКАЯ ЭКСПЕДИЦИЯ</span><span class="muted" id="arcadeRocketAltitude">Высота: 0 км</span></div>
      <div class="arcade-rocket-scene arcade-rocket-scene--svg">
        <svg viewBox="0 0 760 275" role="img" aria-label="Ракета стартует с космодрома в звёздное небо" xmlns="http://www.w3.org/2000/svg">
          <defs><linearGradient id="spaceSky" x2="0" y2="1"><stop stop-color="#17234b"/><stop offset="1" stop-color="#5265a1"/></linearGradient><linearGradient id="rocketHull" x2="1" y2="1"><stop stop-color="#fff"/><stop offset="1" stop-color="#c9d9ee"/></linearGradient></defs>
          <rect width="760" height="275" rx="18" fill="url(#spaceSky)"/>
          <g fill="#fff" opacity=".9"><circle cx="65" cy="41" r="2"/><circle cx="142" cy="84" r="2"/><circle cx="235" cy="34" r="3"/><circle cx="340" cy="75" r="2"/><circle cx="465" cy="28" r="2"/><circle cx="598" cy="67" r="3"/><circle cx="699" cy="40" r="2"/><circle cx="188" cy="128" r="1.5"/><circle cx="520" cy="110" r="2"/></g>
          <circle cx="620" cy="74" r="24" fill="#d7c8ff" opacity=".88"/><ellipse cx="620" cy="75" rx="40" ry="9" fill="none" stroke="#f2d8ff" stroke-width="3" opacity=".7" transform="rotate(-16 620 75)"/>
          <path d="M0 222 105 174 180 213 260 165 343 221 447 173 545 216 642 168 760 219V275H0Z" fill="#263c68"/><path d="M285 275 335 205 425 205 476 275Z" fill="#111d3c"/><path d="M344 204 361 180H400L418 204Z" fill="#d1d9e8"/>
          <g id="arcadeRocketIllustration"><path d="M381 61Q340 91 345 159L381 191 417 159Q422 91 381 61Z" fill="url(#rocketHull)" stroke="#8295c4" stroke-width="3"/><path d="M381 61Q381 34 381 25Q406 52 417 92Z" fill="#ec536c"/><circle cx="381" cy="112" r="15" fill="#56a9e8" stroke="#42658e" stroke-width="5"/><path d="M345 145 318 176 347 177M417 145 444 176 415 177" fill="#e85b72" stroke="#ac405b" stroke-width="4"/><path d="M363 187 381 246 399 187Z" fill="#ffb347"/><path d="M371 190 381 228 391 190Z" fill="#fff3bc"/></g>
          <path d="M0 254H760" stroke="#aab4d4" stroke-width="3" opacity=".4"/><text x="25" y="242" fill="#d5e3ff" font-size="12" font-weight="800">COSMODROME · 01</text>
        </svg>
        <div class="arcade-rocket-height" id="arcadeRocketHeight"></div>
        <span class="arcade-rocket-token" id="arcadeRocketToken">🚀</span>
      </div>
      <p class="muted arcade-arena-caption">Каждый верный ответ включает двигатель и поднимает ракету выше.</p>
    <?php elseif($templateKey==='tower'): ?>
      <div class="arcade-arena-title"><span>🏗️ СТРОИТЕЛЬНЫЙ СИМУЛЯТОР</span><span class="muted">Возведите небоскрёб</span></div>
      <div class="arcade-tower-scene arcade-tower-scene--illustrated">
        <svg viewBox="0 0 760 240" role="img" aria-label="Строительная площадка с башенным краном и растущим зданием" xmlns="http://www.w3.org/2000/svg">
          <defs><linearGradient id="towerSky" x2="0" y2="1"><stop stop-color="#b8ddf3"/><stop offset="1" stop-color="#e8f1ec"/></linearGradient></defs><rect width="760" height="240" rx="18" fill="url(#towerSky)"/><g id="towerDynamicSky" aria-hidden="true"></g><path id="towerGround" d="M0 196H760V240H0Z" fill="#798f7a"/>
          <path d="M125 194V38H142V194M130 38H505V49H130M466 49 510 25 518 34 479 57" stroke="#e7a743" stroke-width="9" fill="none"/><path d="M488 50V113" stroke="#d58d2c" stroke-width="4"/><path d="M465 113H511L500 127H476Z" fill="#f0b957"/>
          <rect x="283" y="95" width="145" height="99" fill="#7189a1" stroke="#42586c" stroke-width="4"/><path d="M283 128H428M283 161H428M330 95V194M380 95V194" stroke="#d6e5ee" stroke-width="4"/><g fill="#ffe49b"><rect x="296" y="106" width="20" height="14"/><rect x="345" y="106" width="20" height="14"/><rect x="394" y="106" width="20" height="14"/><rect x="296" y="139" width="20" height="14"/><rect x="345" y="139" width="20" height="14"/><rect x="394" y="139" width="20" height="14"/></g>
          <path d="M0 212H760" stroke="#d9e8d7" stroke-width="3" stroke-dasharray="15 12"/>
        </svg>
        <div class="arcade-tower-stack" id="arcadeTowerStack"><div class="arcade-tower-base"></div></div>
        <div class="arcade-tower-score">Построено этажей: <b id="arcadeTowerCount">0</b></div>
      </div>
      <p class="muted arcade-arena-caption">Верный ответ — новый этаж. Ошибка заставляет конструкцию пошатнуться.</p>
    <?php elseif($templateKey==='bird'): ?>
      <div class="arcade-arena-title"><span>🐦 ПОЛЁТ ПТИЧКИ</span><span class="arcade-special-lives" id="arcadeLivesHud">Жизни: <b id="arcadeLivesHearts">♥ ♥ ♥</b></span></div>
      <div class="arcade-bird-stage" id="arcadeBirdStage">
        <svg viewBox="0 0 760 250" role="img" aria-label="Птичка летит между зелёными трубами" xmlns="http://www.w3.org/2000/svg">
          <defs><linearGradient id="birdSoloSky" x2="0" y2="1"><stop stop-color="#6fc5f2"/><stop offset="1" stop-color="#daf3ff"/></linearGradient><linearGradient id="birdSoloPipe" x2="0" y2="1"><stop stop-color="#8be174"/><stop offset="1" stop-color="#2c9a55"/></linearGradient></defs>
          <rect width="760" height="250" rx="18" fill="url(#birdSoloSky)"/>
          <g fill="#fff" opacity=".88"><ellipse cx="140" cy="54" rx="44" ry="18"/><ellipse cx="380" cy="40" rx="54" ry="20"/><ellipse cx="620" cy="64" rx="42" ry="16"/></g>
          <path d="M0 205Q110 180 220 202T460 198T760 203V250H0Z" fill="#69b864"/>
          <g id="arcadeBirdPipes" fill="url(#birdSoloPipe)" stroke="#1f7644" stroke-width="5">
            <rect x="275" y="0" width="54" height="72" rx="4"/><rect x="267" y="64" width="70" height="18" rx="4"/><rect x="275" y="158" width="54" height="92" rx="4"/><rect x="267" y="148" width="70" height="18" rx="4"/>
            <rect x="520" y="0" width="54" height="95" rx="4"/><rect x="512" y="87" width="70" height="18" rx="4"/><rect x="520" y="176" width="54" height="74" rx="4"/><rect x="512" y="166" width="70" height="18" rx="4"/>
          </g>
          <g id="arcadeBirdSprite" transform="translate(135 122)">
            <ellipse cx="0" cy="0" rx="28" ry="22" fill="#ffd04f" stroke="#d08824" stroke-width="4"/>
            <path d="M-8 0Q-26 -24 -34 -6Q-22 10 -8 7Z" fill="#eaa63d"/>
            <circle cx="11" cy="-7" r="6" fill="#fff"/><circle cx="13" cy="-7" r="3" fill="#172033"/>
            <path d="M22 -2 40 4 22 10Z" fill="#f28a37"/>
          </g>
        </svg>
      </div>
      <p class="muted arcade-arena-caption">Верный ответ проводит птичку сквозь трубы. Три ошибки завершают полёт.</p>
    <?php else: ?>
      <div class="arcade-arena-title"><span>🗺️ ОХОТА ЗА СОКРОВИЩАМИ</span><span class="muted">Экспедиция по древнему острову</span></div>
      <div class="arcade-treasure-map arcade-treasure-map--illustrated">
        <svg viewBox="0 0 760 255" role="img" aria-label="Карта острова с маршрутом экспедиции к спрятанному сундуку" xmlns="http://www.w3.org/2000/svg"><image href="<?=e(base_url().'/public/images/arcade/treasure.jpg')?>" x="0" y="0" width="760" height="255" preserveAspectRatio="xMidYMid slice"/><path d="M42 190Q105 30 245 90T426 80T705 65" fill="none" stroke="rgba(255,230,140,0.45)" stroke-width="18" stroke-linecap="round"/><path id="arcadeSoloTreasurePath" d="M42 190Q105 30 245 90T426 80T705 65" fill="none" stroke="#fff8d6" stroke-width="6" stroke-dasharray="12 12" stroke-linecap="round"/><circle cx="42" cy="190" r="12" fill="#2e6681" stroke="#fff8d6" stroke-width="4"/><circle cx="705" cy="65" r="14" fill="#f59e0b" stroke="#fff8d6" stroke-width="4"/></svg>
        <span class="arcade-map-player" id="arcadeMapPlayer">🧭</span><span class="arcade-map-treasure">💎</span>
      </div>
      <div class="arcade-treasure-progress"><span id="arcadeTreasureText">Карта исследована на 0%</span><div class="arcade-progress-track"><div id="arcadeTreasureFill"></div></div></div>
      <p class="muted arcade-arena-caption">Собирайте подсказки правильными ответами и открывайте путь к кладу.</p>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <form method="post" action="" id="arcadeAnswerForm" class="card arcade-question-card">
    <input type="hidden" name="csrf" value="<?=csrf()?>">
    <input type="hidden" name="arcade_question_ids" value="<?=e(json_encode($questionIds,JSON_UNESCAPED_UNICODE))?>">
    <input type="hidden" name="arcade_answers" id="arcadeAnswersPayload" value="[]">
    <?php foreach($items as $i=>$item): ?>
      <article class="arcade-question" data-index="<?=$i?>" data-id="<?=(int)$item['id']?>" data-correct="<?=e($item['correct_answer'])?>" <?=$i===0?'':'hidden'?>>
        <div class="arcade-question-top"><span class="quiz-type-badge"><?=e($template['title'])?></span><span class="muted">Запитання <?=$i+1?> з <?=count($items)?></span></div>
        <?php if(($quiz['quiz_type']??'')==='qa'): ?>
          <div class="qa-play-grid arcade-qa-split arcade-qa-answers-below">
            <section class="qa-pane qa-question-pane" aria-label="Вопрос">
              <div class="qa-pane-label">ВОПРОС</div>
              <?php if(!empty($item['image_path'])): ?><img class="qa-question-image" src="<?=e(asset_url($item['image_path']))?>" alt="Иллюстрация к вопросу"><?php endif; ?>
              <h2><?=e($item['prompt'])?></h2>
            </section>
            <section class="qa-pane qa-answer-pane" aria-label="Варианты ответа">
              <div class="qa-pane-label">ОТВЕТ</div>
              <?php if($templateKey==='mole'): ?><p class="arcade-mole-instruction">Нажмите на зверька с правильным ответом.</p><div class="arcade-mole-board" data-mole-board aria-label="Нажмите на животное с нужным ответом"></div><?php endif; ?>
              <div class="arcade-choice-grid" <?=$templateKey==='mole'?'hidden':''?>>
                <?php foreach($item['options'] as $option): $optionText=is_array($option)?(string)$option['text']:(string)$option; ?>
                  <button type="button" class="arcade-choice" data-answer="<?=e($optionText)?>"><span><?=e($optionText)?></span></button>
                <?php endforeach; ?>
              </div>
            </section>
          </div>
        <?php else: ?>
          <h2><?=e($item['prompt'])?></h2>
          <?php if(!empty($item['image_path'])): ?><img class="question-image" src="<?=e(asset_url($item['image_path']))?>" alt="Иллюстрация к вопросу"><?php endif; ?>
          <?php if($templateKey==='mole'): ?><p class="arcade-mole-instruction">Нажмите на зверька с правильным ответом.</p><div class="arcade-mole-board" data-mole-board aria-label="Нажмите на животное с нужным ответом"></div><?php endif; ?>
          <div class="arcade-choice-grid" <?=$templateKey==='mole'?'hidden':''?>>
            <?php foreach($item['options'] as $option): $optionText=is_array($option)?(string)$option['text']:(string)$option; ?>
              <button type="button" class="arcade-choice" data-answer="<?=e($optionText)?>"><span><?=e($optionText)?></span></button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    <div class="arcade-feedback" id="arcadeFeedback" aria-live="polite">Выберите ответ, чтобы сделать ход.</div>
    <div class="arcade-footer"><span class="muted" id="arcadeSpeedHint">Быстрый ответ приносит больше игровых очков.</span><button type="button" class="btn primary" id="arcadeNext" disabled>Следующий вопрос →</button></div>
  </form>
</div>
<script defer src="<?=e(base_url().'/public/js/arcade-game-1.js?v=11')?>"></script>
