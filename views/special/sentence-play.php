<div class="section-title">
  <div>
    <span class="eyebrow">ПЕРЕМІШАНІ СЛОВА</span>
    <h1><?=e($item['quiz_title'] ?? 'Складання речення')?></h1>
    <?php if(trim((string)$item['prompt'])!==''):?><p class="muted"><?=e($item['prompt'])?></p><?php endif;?>
  </div>
</div>

<?php if(!empty($item['image_path'])): ?><div class="card game-play-card"><div class="editor-image-wrap"><img class="editor-image" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""></div></div><?php endif; ?>
<div class="card game-play-card" id="sentenceGameCard" data-interaction-settings="<?=e(json_encode(qs_interaction_settings_for_row($item ?? [], 'sentence'), JSON_UNESCAPED_UNICODE))?>">
  <div class="audio-tools">
    <?php if(!empty($item['audio_url'])): ?>
      <audio controls preload="none" src="<?=e(base_url().'/'.$item['audio_url'])?>"></audio>
    <?php endif; ?>
    <button type="button" class="btn ghost" id="speakSentence">🔊 Озвучить</button>
    <button type="button" class="btn ghost" id="googleSentence">🌐 Google</button>
  </div>

  <p class="muted">Перетягуйте слова між блоками або натискайте на слово, щоб перемістити його. Змінюйте порядок слів перетягуванням.</p>

  <h3>Доступні слова</h3>
  <div id="wordBank" class="word-drop-zone"></div>

  <h3>Ваше речення</h3>
  <div id="wordAnswer" class="word-drop-zone answer-zone"></div>

  <div class="actions">
    <button type="button" id="checkSentence" class="btn primary">Перевірити</button>
    <button type="button" id="resetSentence" class="btn ghost">Скинути</button>
  </div>
  <div id="sentenceResult" class="flash" hidden></div>
</div>

<script src="<?=e(base_url().'/public/js/qs-drag-sort.js?v=7')?>"></script>
<script>
(() => {
  const words = <?=json_encode(array_column($words,'word_text'),JSON_UNESCAPED_UNICODE)?>;
  const card=document.getElementById('sentenceGameCard')||document.querySelector('.game-play-card');
  const settings=window.QSDragSort?.parseSettings(card);
  const bank=document.getElementById('wordBank');
  const answer=document.getElementById('wordAnswer');
  let tokenSeq=0;
  function makeWord(text){
    const el=document.createElement('div');
    el.className='word-chip';el.textContent=text;el.dataset.token=String(tokenSeq++);
    el.tabIndex=0;el.setAttribute('role','button');el.setAttribute('aria-label','Перемістити слово '+text);
    return el;
  }
  words.forEach(word=>bank.appendChild(makeWord(word)));
  const dnd=window.QSDragSort?.mountPointer({root:card,zoneSelector:'#wordBank,#wordAnswer',tileSelector:'.word-chip',settings});

  document.getElementById('checkSentence').onclick=async()=>{
    const got=[...answer.children].map(x=>x.textContent.trim()).join(' ');
    const r=document.getElementById('sentenceResult'),button=document.getElementById('checkSentence');
    if(!got.trim()){r.hidden=false;r.textContent='Спочатку складіть речення.';return;}
    button.disabled=true;button.textContent='Перевіряємо…';
    const fd=new FormData();fd.append('csrf',<?=json_encode(csrf())?>);fd.append('mode','sentence');fd.append('quiz_id',String(<?= (int)$item['quiz_id'] ?>));fd.append('item_id',String(<?= (int)$item['id'] ?>));fd.append('answer',got);
    try{const response=await fetch(<?=json_encode(url('exercise-check'))?>,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});const data=await response.json();if(!response.ok||!data.ok)throw new Error(data.error||'Перевірка не вдалася.');r.hidden=false;r.textContent=data.correct?'✅ Правильно!':'❌ Порядок слів неправильний. Правильна відповідь: '+data.correct_answer;r.classList.toggle('is-correct',!!data.correct);r.classList.toggle('is-wrong',!data.correct);button.textContent='Перевірено';}
    catch(error){r.hidden=false;r.textContent=error.message;button.disabled=false;button.textContent='Перевірити';}
  };
  document.getElementById('resetSentence').onclick=()=>{
    [...answer.children].forEach(x=>bank.appendChild(x));
    const chips=[...bank.children];
    if(!settings||settings.shuffle_on_start!==false){for(let i=chips.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[chips[i],chips[j]]=[chips[j],chips[i]];}}
    chips.forEach(x=>bank.appendChild(x));
    const r=document.getElementById('sentenceResult');r.hidden=true;r.textContent='';
  };
  function speak(text){if(!text||!('speechSynthesis'in window))return;if(window.qsSpeak)window.qsSpeak(text,'en-US');else{speechSynthesis.cancel();const u=new SpeechSynthesisUtterance(text);u.lang='en-US';speechSynthesis.speak(u);}}
  document.getElementById('speakSentence').onclick=()=>speak([...answer.children].map(x=>x.textContent.trim()).join(' '));
  document.getElementById('googleSentence').onclick=()=>window.open('https://translate.google.com/?sl=auto&tl=en&text='+encodeURIComponent([...answer.children].map(x=>x.textContent.trim()).join(' '))+'&op=translate','_blank');
})();
</script>
