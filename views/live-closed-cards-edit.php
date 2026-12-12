<?php
$liveQuestion = $questions[0] ?? [];
$payload = json_decode((string)($liveQuestion['payload_json'] ?? ''), true);
$rawClosedCards = is_array($payload['cards'] ?? null) ? $payload['cards'] : [];
$closedCards = function_exists('live_normalize_closed_cards') ? live_normalize_closed_cards($rawClosedCards) : $rawClosedCards;
$shuffleCards = !empty($payload['shuffle_cards']);
$cardCount = count($closedCards);
?>
<div class="page-head live-head">
  <div>
    <a class="back" href="<?=url('live-quiz/'.$quiz['id'])?>">← До Live-квізу</a>
    <span class="eyebrow">LIVE · ЗАКРИТІ КАРТКИ</span>
    <h1>Редагування закритих карток</h1>
    <p class="muted">На закритій стороні видно лише номер. Усередині можна розмістити інформацію, тест, вставку слова, складання речення або складання слова.</p>
  </div>
</div>

<form method="post" enctype="multipart/form-data" class="stack" id="live-closed-cards-form">
  <input type="hidden" name="csrf" value="<?=e(csrf())?>">
  <section class="card form live-closed-cards-settings">
    <label>Назва набору
      <input type="text" name="title" required maxlength="180" value="<?=e($quiz['title'] ?? '')?>">
    </label>
    <label>Час на гру, секунди <span class="muted">(від 30 до 600)</span>
      <input type="number" name="time_limit" min="30" max="600" step="1" required value="<?=e((int)($liveQuestion['time_limit'] ?? 120))?>">
    </label>
    <label class="inline-check live-shuffle-setting"><input type="checkbox" name="shuffle_cards" value="1" <?=$shuffleCards ? 'checked' : ''?>> Перемішувати картки в кожному новому запуску Live (усі учасники бачитимуть однаковий порядок)</label>
  </section>

  <div class="section-title live-closed-cards-editor-heading">
    <div><h2>Вміст карток</h2><p class="muted">Зовні завжди видно лише номер; тип і вміст відкриваються після натискання.</p></div>
    <span class="pill" id="live-card-count"><?=$cardCount?> карток</span>
  </div>

  <div class="stack" id="live-closed-card-list">
    <?php foreach ($closedCards as $i => $card):
      $cardType = ($card['content_type'] ?? 'info') === 'question' ? 'question' : (($card['content_type'] ?? '') === 'task' ? (string)($card['task_type'] ?? 'fill') : 'info');
      $imagePath = (string)($card['image_path'] ?? '');
      $audioPath = (string)($card['audio_url'] ?? '');
      $options = array_values((array)($card['options'] ?? []));
      if ($cardType === 'question' && count($options) < 2) $options = array_pad($options, 2, '');
      $correctIndex = (int)($card['correct_option_index'] ?? 0);
      if ($correctIndex < 0 || !isset($options[$correctIndex])) $correctIndex = 0;
      $taskPayload = (array)($card['task_payload'] ?? []);
      $optionsJson = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      $taskJson = json_encode($taskPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      $taskSentence = (string)($taskPayload['sentence_template'] ?? $taskPayload['sentence'] ?? '');
      $taskAnswer = (string)($taskPayload['correct_answer'] ?? '');
      $taskOptions = implode("\n", (array)($taskPayload['options'] ?? []));
    ?>
      <article class="card live-closed-card-editor" data-live-card>
        <input type="hidden" name="card_id[]" value="<?=e((string)($card['id'] ?? 'card-'.$i))?>">
        <header class="live-closed-card-editor-head">
          <div><span class="eyebrow">КАРТКА <span data-card-number><?=$i + 1?></span></span><b data-card-title><?=$cardType === 'question' ? 'Картка із запитанням' : ($cardType === 'info' ? 'Інформаційна картка' : 'Інтерактивне завдання')?></b></div>
          <button type="button" class="btn danger small" data-remove-card>Видалити картку</button>
        </header>
        <label>Тип картки
          <select name="card_type[]" data-card-type>
            <option value="info" <?=$cardType === 'info' ? 'selected' : ''?>>Інформаційна картка</option>
            <option value="question" <?=$cardType === 'question' ? 'selected' : ''?>>Запитання з варіантами відповіді</option>
            <option value="fill" <?=$cardType === 'fill' ? 'selected' : ''?>>Вставити пропущене слово</option>
            <option value="sentence" <?=$cardType === 'sentence' ? 'selected' : ''?>>Скласти речення</option>
            <option value="letters" <?=$cardType === 'letters' ? 'selected' : ''?>>Скласти слово з літер</option>
          </select>
        </label>

        <div data-prompt-fields <?=in_array($cardType, ['question','fill','sentence','letters'], true) ? '' : 'hidden'?> class="live-card-prompt-fields">
          <label>Завдання / інструкція
            <textarea name="card_label[]" data-card-question rows="2" maxlength="1000" <?=in_array($cardType, ['question','fill','sentence','letters'], true) ? 'required' : ''?>><?=e((string)($card['question_text'] ?? ''))?></textarea>
          </label>
        </div>
        <div data-question-fields <?=$cardType === 'question' ? '' : 'hidden'?> class="live-card-question-fields">
          <div class="live-card-options-editor">
            <div class="live-card-options-heading"><b>Варіанти відповіді</b><span class="muted">Позначте правильний варіант.</span></div>
            <div data-options-ui></div>
            <button type="button" class="btn ghost small" data-add-option>＋ Додати варіант</button>
          </div>
        </div>

        <div data-info-fields <?=$cardType === 'info' ? '' : 'hidden'?> class="live-card-info-fields">
          <label>Вміст картки після відкриття
            <textarea name="card_text[]" data-card-text rows="3" maxlength="5000" placeholder="Введіть текст, який побачить учень після відкриття картки"><?=e((string)($card['text_content'] ?? ''))?></textarea>
          </label>
        </div>
        <div data-task-fields <?=in_array($cardType, ['fill','sentence','letters'], true) ? '' : 'hidden'?> class="live-card-task-fields">
          <div data-task-fill <?=$cardType === 'fill' ? '' : 'hidden'?> class="live-card-task-kind">
            <label>Речення з пропуском (використайте _____ або {{blank}})
              <textarea data-task-sentence rows="2" maxlength="1500" placeholder="She _____ to school every day."><?=e($taskSentence)?></textarea>
            </label>
            <label>Правильне слово<input type="text" data-task-answer maxlength="200" value="<?=e($taskAnswer)?>" placeholder="goes"></label>
            <label>Варіанти слів (кожен з нового рядка)
              <textarea data-task-options rows="3" maxlength="1000" placeholder="goes&#10;go&#10;going&#10;gone"><?=e($taskOptions)?></textarea>
            </label>
            <label class="inline-check"><input type="checkbox" data-task-manual <?=!empty($taskPayload['allow_manual']) ? 'checked' : ''?>> Дозволити також ручне введення відповіді</label>
          </div>
          <div data-task-sentence-fields <?=$cardType === 'sentence' ? '' : 'hidden'?> class="live-card-task-kind">
            <label>Правильне речення<input type="text" data-task-sentence-value maxlength="1500" value="<?=e((string)($taskPayload['sentence'] ?? ''))?>" placeholder="I usually go to school by bus."></label>
            <p class="muted">Слова автоматично перемішаються. Однакові слова матимуть різні внутрішні ID.</p>
          </div>
          <div data-task-letters <?=$cardType === 'letters' ? '' : 'hidden'?> class="live-card-task-kind">
            <label>Правильне слово<input type="text" data-task-letters-value maxlength="100" value="<?=e($taskAnswer)?>" placeholder="APPLE"></label>
            <p class="muted">Кожна літера матиме власний ID, навіть якщо символи повторюються.</p>
          </div>
        </div>
        <input type="hidden" name="card_options_json[]" data-options-json value="<?=e($optionsJson ?: '[]')?>">
        <input type="hidden" name="card_correct_option_index[]" data-correct-index value="<?=$correctIndex?>">
        <input type="hidden" name="card_task_json[]" data-task-json value="<?=e($taskJson ?: '{}')?>">

        <div class="grid2 live-closed-card-media-fields">
          <label>Посилання на зображення
            <input type="url" name="card_image_url[]" value="<?=e($imagePath)?>" placeholder="https://example.com/image.jpg" inputmode="url">
          </label>
          <label>Завантажити зображення з пристрою
            <input type="file" name="card_image_file_<?=$i?>" accept="image/jpeg,image/png,image/webp,image/gif" data-media-kind="image" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>">
          </label>
        </div>
        <?php if ($imagePath !== ''): ?>
          <div class="live-closed-card-preview"><img src="<?=e(asset_url($imagePath))?>" alt="Попередній перегляд зображення" loading="lazy"><label class="inline-check"><input type="checkbox" name="clear_image_ids[]" value="<?=e((string)($card['id'] ?? 'card-'.$i))?>"> Видалити зображення</label></div>
        <?php else: ?>
          <input type="hidden" name="clear_image_ids[]" value="">
        <?php endif; ?>
        <label>Посилання на аудіо
          <input type="text" name="card_audio_url[]" value="<?=e($audioPath)?>" placeholder="https://example.com/audio.mp3 або файл у public/uploads">
        </label>
        <label>Завантажити аудіо з пристрою
          <input type="file" name="card_audio_file_<?=$i?>" accept="audio/mpeg,audio/wav,audio/ogg,audio/webm,audio/mp4,audio/x-m4a" data-media-kind="audio">
        </label>
        <?php if ($audioPath !== ''): ?>
          <audio class="live-closed-card-audio-preview" controls preload="none" src="<?=e(asset_url($audioPath))?>"></audio>
          <label class="inline-check"><input type="checkbox" name="clear_audio_ids[]" value="<?=e((string)($card['id'] ?? 'card-'.$i))?>"> Видалити аудіо</label>
        <?php else: ?>
          <input type="hidden" name="clear_audio_ids[]" value="">
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>

  <div class="actions">
    <button type="button" class="btn ghost" id="live-add-closed-card">＋ Додати картку</button>
    <button type="submit" class="btn primary">Зберегти зміни</button>
    <a class="btn ghost" href="<?=url('live-quiz/'.$quiz['id'])?>">Скасувати</a>
  </div>
</form>

<style>
.live-closed-cards-settings{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(220px,.6fr);gap:14px;align-items:end}
.live-closed-card-editor{display:grid;gap:14px}
.live-closed-card-editor-head{display:flex;align-items:center;justify-content:space-between;gap:12px}
.live-closed-card-editor-head>div{display:grid;gap:4px}
.live-closed-card-media-fields{gap:12px}
.live-closed-card-preview{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.live-closed-card-preview img{width:min(220px,100%);max-height:150px;object-fit:contain;border:1px solid var(--line);border-radius:10px;background:var(--surface-soft)}
.inline-check{display:inline-flex;align-items:center;gap:8px;width:max-content}
.inline-check input{width:auto}
.live-closed-card-audio-preview{max-width:min(420px,100%)}
.live-card-options-editor{display:grid;gap:10px;padding:14px;border:1px solid var(--line);border-radius:10px;background:var(--surface-soft)}
.live-card-options-heading{display:flex;flex-wrap:wrap;gap:8px;align-items:baseline}
.live-card-option-row{display:grid;grid-template-columns:24px minmax(0,1fr) auto;gap:8px;align-items:center}
.live-card-option-row input[type=radio]{width:18px;height:18px;margin:auto}
.live-card-option-row input[type=text]{min-width:0}
.live-card-options-empty{color:var(--muted);font-size:13px}
[hidden]{display:none!important}
@media(max-width:680px){.live-closed-cards-settings{grid-template-columns:1fr}.live-closed-card-editor-head{align-items:flex-start;flex-direction:column}.live-card-option-row{grid-template-columns:24px minmax(0,1fr) auto}}
</style>
<script>
(function(){
  'use strict';
  const list=document.getElementById('live-closed-card-list');
  const count=document.getElementById('live-card-count');
  const add=document.getElementById('live-add-closed-card');
  const form=document.getElementById('live-closed-cards-form');
  if(!list||!add||!form)return;
  const esc=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
  const uid=()=>((window.crypto&&crypto.randomUUID)?crypto.randomUUID():('tile-'+Date.now().toString(36)+'-'+Math.random().toString(36).slice(2)));
  const parseJson=(raw,fallback)=>{try{const value=JSON.parse(raw||'');return value&&typeof value==='object'?value:fallback;}catch(_){return fallback;}};
  const parseOptions=card=>{const value=parseJson(card.querySelector('[data-options-json]')?.value||'[]',[]);return Array.isArray(value)?value.map(x=>String(x??'')):[];};
  const parseTask=card=>{const value=parseJson(card.querySelector('[data-task-json]')?.value||'{}',{});return value&&typeof value==='object'?value:{};};
  const splitWords=value=>String(value||'').trim().split(/\s+/u).filter(Boolean);
  const splitLetters=value=>Array.from(String(value||''));
  const stableItems=(parts,oldItems)=>{
    const old=Array.isArray(oldItems)?oldItems:[];
    const canKeep=old.length===parts.length&&old.every((item,index)=>String(item?.text??'')===parts[index]);
    return canKeep?old.map((item,index)=>({id:String(item.id||uid()),text:parts[index],order:index})):parts.map((text,index)=>({id:uid(),text,order:index}));
  };
  const syncOptions=card=>{
    const rows=[...card.querySelectorAll('[data-option-row]')],values=[];let correct=-1;
    rows.forEach(row=>{const text=(row.querySelector('[data-option-text]')?.value||'').trim();if(!text)return;if(row.querySelector('[data-correct-option]')?.checked)correct=values.length;values.push(text);});
    const json=card.querySelector('[data-options-json]'),idx=card.querySelector('[data-correct-index]');
    if(json)json.value=JSON.stringify(values);if(idx)idx.value=String(correct);
  };
  const renderOptions=card=>{
    const box=card.querySelector('[data-options-ui]');if(!box)return;
    let values=parseOptions(card);if(!values.length)values=['',''];
    const oldIndex=Number(card.querySelector('[data-correct-index]')?.value??0);
    const correct=oldIndex>=0&&oldIndex<values.length?oldIndex:0;
    box.innerHTML=values.map((value,i)=>`<div class="live-card-option-row" data-option-row><input type="radio" data-correct-option name="correct_${esc(card.querySelector('[name="card_id[]"]')?.value||'card')}" value="${i}" ${i===correct?'checked':''} aria-label="Позначити варіант ${i+1} правильним"><input type="text" data-option-text maxlength="500" value="${esc(value)}" placeholder="Варіант відповіді ${i+1}"><button type="button" class="btn ghost small" data-remove-option aria-label="Видалити варіант ${i+1}">×</button></div>`).join('');
    syncOptions(card);
  };
  const syncTask=card=>{
    const type=card.querySelector('[data-card-type]')?.value||'';
    if(!['fill','sentence','letters'].includes(type))return;
    const old=parseTask(card);let payload={};
    if(type==='fill'){
      const options=(card.querySelector('[data-task-options]')?.value||'').split(/\r?\n/).map(v=>v.trim()).filter(Boolean);
      payload={sentence_template:(card.querySelector('[data-task-sentence]')?.value||'').trim(),correct_answer:(card.querySelector('[data-task-answer]')?.value||'').trim(),options,allow_manual:!!card.querySelector('[data-task-manual]')?.checked};
    }else if(type==='sentence'){
      const sentence=(card.querySelector('[data-task-sentence-value]')?.value||'').trim();
      const words=splitWords(sentence);
      payload={sentence,tokens:stableItems(words,old.tokens)};
    }else{
      const correctAnswer=(card.querySelector('[data-task-letters-value]')?.value||'').trim();
      const chars=splitLetters(correctAnswer);
      payload={correct_answer:correctAnswer,letters:stableItems(chars,old.letters)};
    }
    const target=card.querySelector('[data-task-json]');if(target)target.value=JSON.stringify(payload);
  };
  const updateCard=card=>{
    const type=card.querySelector('[data-card-type]')?.value||'info';
    const isQuestion=type==='question',isInfo=type==='info',isTask=['fill','sentence','letters'].includes(type);
    const prompt=card.querySelector('[data-prompt-fields]'),question=card.querySelector('[data-question-fields]'),info=card.querySelector('[data-info-fields]'),task=card.querySelector('[data-task-fields]'),promptText=card.querySelector('textarea[data-card-question]');
    if(prompt)prompt.hidden=!isQuestion&&!isTask;if(question)question.hidden=!isQuestion;if(info)info.hidden=!isInfo;if(task)task.hidden=!isTask;
    if(promptText){promptText.required=isQuestion||isTask;}
    const fill=card.querySelector('[data-task-fill]'),sentence=card.querySelector('[data-task-sentence-fields]'),letters=card.querySelector('[data-task-letters]');
    if(fill)fill.hidden=type!=='fill';if(sentence)sentence.hidden=type!=='sentence';if(letters)letters.hidden=type!=='letters';
    const title=card.querySelector('[data-card-title]');if(title)title.textContent=isQuestion?'Картка із запитанням':(isInfo?'Інформаційна картка':({fill:'Вставити пропущене слово',sentence:'Скласти речення',letters:'Скласти слово'}[type]||'Інтерактивне завдання'));
    const addOption=card.querySelector('[data-add-option]');if(addOption)addOption.hidden=!isQuestion;
    if(isQuestion)renderOptions(card);else syncOptions(card);
    if(isTask)syncTask(card);
  };
  const refresh=()=>{
    const cards=[...list.querySelectorAll('[data-live-card]')];cards.forEach((card,index)=>{const n=card.querySelector('[data-card-number]');if(n)n.textContent=String(index+1);});
    if(count)count.textContent=`${cards.length} карток`;
  };
  const initCard=card=>updateCard(card);
  list.querySelectorAll('[data-live-card]').forEach(initCard);
  const newCardMarkup=id=>`<article class="card live-closed-card-editor" data-live-card>
    <input type="hidden" name="card_id[]" value="${esc(id)}">
    <header class="live-closed-card-editor-head"><div><span class="eyebrow">КАРТКА <span data-card-number></span></span><b data-card-title>Інформаційна картка</b></div><button type="button" class="btn danger small" data-remove-card>Видалити картку</button></header>
    <label>Тип картки<select name="card_type[]" data-card-type><option value="info" selected>Інформаційна картка</option><option value="question">Запитання з варіантами відповіді</option><option value="fill">Вставити пропущене слово</option><option value="sentence">Скласти речення</option><option value="letters">Скласти слово з літер</option></select></label>
    <div data-prompt-fields hidden class="live-card-prompt-fields"><label>Завдання / інструкція<textarea name="card_label[]" data-card-question rows="2" maxlength="1000"></textarea></label></div>
    <div data-question-fields hidden class="live-card-question-fields"><div class="live-card-options-editor"><div class="live-card-options-heading"><b>Варіанти відповіді</b><span class="muted">Позначте правильний варіант.</span></div><div data-options-ui></div><button type="button" class="btn ghost small" data-add-option>＋ Додати варіант</button></div></div>
    <div data-info-fields class="live-card-info-fields"><label>Вміст картки після відкриття<textarea name="card_text[]" data-card-text rows="3" maxlength="5000"></textarea></label></div>
    <div data-task-fields hidden class="live-card-task-fields">
      <div data-task-fill hidden class="live-card-task-kind"><label>Речення з пропуском (використайте _____ або {{blank}})<textarea data-task-sentence rows="2" maxlength="1500" placeholder="She _____ to school every day."></textarea></label><label>Правильне слово<input type="text" data-task-answer maxlength="200" placeholder="goes"></label><label>Варіанти слів (кожен з нового рядка)<textarea data-task-options rows="3" maxlength="1000" placeholder="goes&#10;go&#10;going&#10;gone"></textarea></label><label class="inline-check"><input type="checkbox" data-task-manual> Дозволити також ручне введення відповіді</label></div>
      <div data-task-sentence-fields hidden class="live-card-task-kind"><label>Правильне речення<input type="text" data-task-sentence-value maxlength="1500" placeholder="I usually go to school by bus."></label><p class="muted">Слова автоматично перемішаються; повторювані слова матимуть окремі ID.</p></div>
      <div data-task-letters hidden class="live-card-task-kind"><label>Правильне слово<input type="text" data-task-letters-value maxlength="100" placeholder="APPLE"></label><p class="muted">Кожна літера матиме окремий ID, навіть якщо символи повторюються.</p></div>
    </div>
    <input type="hidden" name="card_options_json[]" data-options-json value='[]'><input type="hidden" name="card_correct_option_index[]" data-correct-index value="-1"><input type="hidden" name="card_task_json[]" data-task-json value="{}">
    <div class="grid2 live-closed-card-media-fields"><label>Посилання на зображення<input type="url" name="card_image_url[]" placeholder="https://example.com/image.jpg" inputmode="url"></label><label>Завантажити зображення з пристрою<input type="file" name="card_image_file_temp" accept="image/jpeg,image/png,image/webp,image/gif" data-media-kind="image" data-max-bytes="<?= (int)($qsUploadMaxBytes ?? 8388608) ?>"></label></div>
    <input type="hidden" name="clear_image_ids[]" value=""><label>Посилання на аудіо<input type="text" name="card_audio_url[]" placeholder="https://example.com/audio.mp3 або файл у public/uploads"></label><label>Завантажити аудіо з пристрою<input type="file" name="card_audio_file_temp" accept="audio/mpeg,audio/wav,audio/ogg,audio/webm,audio/mp4,audio/x-m4a" data-media-kind="audio"></label><input type="hidden" name="clear_audio_ids[]" value=""></article>`;
  add.addEventListener('click',()=>{
    const id=uid();const template=document.createElement('template');template.innerHTML=newCardMarkup(id).trim();const card=template.content.firstElementChild;list.appendChild(card);initCard(card);refresh();card.scrollIntoView({behavior:'smooth',block:'center'});
  });
  list.addEventListener('change',event=>{
    const card=event.target.closest('[data-live-card]');if(!card)return;
    if(event.target.matches('[data-card-type]')){updateCard(card);refresh();}
    if(event.target.matches('[data-correct-option]'))syncOptions(card);
    if(event.target.matches('[data-task-manual]'))syncTask(card);
  });
  list.addEventListener('input',event=>{
    const card=event.target.closest('[data-live-card]');if(!card)return;
    if(event.target.matches('[data-option-text]'))syncOptions(card);
    if(event.target.matches('[data-task-sentence],[data-task-answer],[data-task-options],[data-task-sentence-value],[data-task-letters-value]'))syncTask(card);
  });
  list.addEventListener('click',event=>{
    const card=event.target.closest('[data-live-card]');if(!card)return;
    if(event.target.closest('[data-add-option]')){
      const values=parseOptions(card);if(values.length>=8){alert('Можна додати не більше восьми варіантів.');return;}
      values.push('');card.querySelector('[data-options-json]').value=JSON.stringify(values);renderOptions(card);
    }
    if(event.target.closest('[data-remove-option]')){
      const rows=[...card.querySelectorAll('[data-option-row]')],row=event.target.closest('[data-option-row]');if(rows.length<=2){alert('Потрібно щонайменше два варіанти відповіді.');return;}
      const removedIndex=rows.indexOf(row),wasCorrect=!!row.querySelector('[data-correct-option]')?.checked;row.remove();
      const remaining=[...card.querySelectorAll('[data-option-row]')];if(wasCorrect&&remaining[0])remaining[0].querySelector('[data-correct-option]').checked=true;else if(removedIndex===0&&remaining[0])remaining[0].querySelector('[data-correct-option]').checked=true;
      syncOptions(card);
    }
    if(event.target.closest('[data-remove-card]')){
      const cards=list.querySelectorAll('[data-live-card]');if(cards.length<=1){alert('У Live-грі має залишитися щонайменше одна картка.');return;}
      card.remove();refresh();
    }
  });
  form.addEventListener('submit',event=>{
    const cards=[...list.querySelectorAll('[data-live-card]')];if(!cards.length){event.preventDefault();alert('Додайте хоча б одну картку.');return;}
    let invalidMessage='';
    cards.forEach((card,index)=>{
      const type=card.querySelector('[data-card-type]')?.value||'info';
      const prompt=(card.querySelector('[data-card-question]')?.value||'').trim();
      const text=(card.querySelector('[data-card-text]')?.value||'').trim();
      const image=(card.querySelector('[name="card_image_url[]"]')?.value||'').trim(),audio=(card.querySelector('[name="card_audio_url[]"]')?.value||'').trim();
      const imgFile=card.querySelector('[data-media-kind="image"]')?.files?.length,audioFile=card.querySelector('[data-media-kind="audio"]')?.files?.length;
      if(type==='question'){
        syncOptions(card);const options=parseOptions(card),correct=Number(card.querySelector('[data-correct-index]')?.value??-1);
        if(!prompt||options.length<2||options.length>8||correct<0||correct>=options.length)invalidMessage='Для картки-запитання потрібні інструкція, 2–8 варіантів і позначена правильна відповідь.';
      }else if(type==='info'){
        if(!text&&!image&&!audio&&!imgFile&&!audioFile)invalidMessage='Інформаційна картка має містити текст, зображення або аудіо.';
      }else if(type==='fill'){
        syncTask(card);const task=parseTask(card),options=task.options||[];
        if(!prompt||!task.sentence_template||!(/_{3,}|\{\{blank\}\}/i.test(task.sentence_template))||!task.correct_answer)invalidMessage='Для вставки слова потрібні інструкція, речення з пропуском і правильне слово.';
        else if(!task.allow_manual&&(options.length<2||!options.some(v=>String(v).toLocaleLowerCase()===String(task.correct_answer).toLocaleLowerCase())))invalidMessage='Додайте щонайменше два варіанти та включіть до них правильне слово або дозвольте ручне введення.';
      }else if(type==='sentence'){
        syncTask(card);const task=parseTask(card);if(!prompt||splitWords(task.sentence).length<2)invalidMessage='Для складання речення введіть інструкцію та правильне речення щонайменше з двох слів.';
      }else if(type==='letters'){
        syncTask(card);const task=parseTask(card);if(!prompt||splitLetters(task.correct_answer).length<2)invalidMessage='Для складання слова введіть інструкцію та слово щонайменше з двох літер.';
      }
      card.querySelectorAll('input[type="file"]').forEach(file=>{const kind=file.dataset.mediaKind;if(kind==='image')file.name='card_image_file_'+index;else if(kind==='audio')file.name='card_audio_file_'+index;});
    });
    if(invalidMessage){event.preventDefault();alert(invalidMessage);const first=cards.find(card=>{const t=card.querySelector('[data-card-type]')?.value;return t==='fill'||t==='sentence'||t==='letters'||t==='question'||t==='info';});first?.scrollIntoView({behavior:'smooth',block:'center'});return;}
  });
  refresh();
})();
</script>
