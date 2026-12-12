<div class="qs-quiz-page">
  <div class="page-head qs-quiz-page__head">
    <div>
      <span class="eyebrow">ВСТАВКА СЛОВА</span>
      <h1><?=e($quiz['title'])?></h1>
      <p class="muted">Весь квіз на одній сторінці · <?=count($items)?> завдань</p>
    </div>
  </div>

  <div class="qs-quiz-list" id="fillQuiz" data-check-url="<?=e(url('exercise-check'))?>" data-quiz-id="<?=(int)$quiz['id']?>" data-interaction-settings="<?=e(json_encode(qs_interaction_settings_for_row($quiz ?? [], 'fill'), JSON_UNESCAPED_UNICODE))?>">
  <?php foreach($items as $i=>$item): $mode=$item['answer_mode']??'choice'; ?>
    <article class="card fill-quiz-card" data-item-id="<?=e($item['id'])?>" data-mode="<?=e($mode)?>">
      <div class="fill-quiz-card__top">
        <span class="question-number"><?=($i+1)?></span>
        <?php if(!empty($item['audio_url'])): ?>
          <audio class="inline-audio" controls preload="none" src="<?=e($item['audio_url'])?>"></audio>
        <?php endif; ?>
        <button type="button" class="btn ghost fill-speak">🔊 Озвучити</button>
      </div>

      <?php if(!empty($item['image_path'])): ?><div class="editor-image-wrap"><img class="editor-image" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""></div><?php endif; ?>
      <div class="fill-sentence" data-template="<?=e($item['sentence_template'])?>"></div>

      <?php if(empty($item['options'])): ?>
      <p class="muted">Підказок немає — впишіть відповідь у пропуск.</p>
      <?php elseif($mode==='choice'): ?>
      <div class="fill-choice-bank">
        <?php foreach($item['options'] as $o): ?>
          <button type="button" class="btn ghost fill-option" data-value="<?=e($o['option_text'])?>"><?=e($o['option_text'])?></button>
        <?php endforeach; ?>
      </div>
      <?php elseif($mode==='drag'): ?>
      <div class="fill-drag-bank">
        <span class="muted">Перетягніть слово у пропуск або натисніть на пропуск і слово (повторний клік по заповненому пропуску повертає слово)</span>
        <div class="fill-drag-options">
          <?php foreach($item['options'] as $o): ?>
            <div class="qs-word fill-draggable" draggable="false"><?=e($o['option_text'])?></div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="exercise-check-row"><button type="button" class="btn primary fill-check-question" data-check-fill disabled>✓ Перевірити результат</button><span class="fill-feedback exercise-check-feedback" data-check-feedback hidden role="status" aria-live="polite"></span></div>
    </article>
  <?php endforeach; ?>
  </div>

  <div class="qs-quiz-finish">
    <button type="button" class="btn primary" id="finishFillQuiz" disabled>Завершити</button>
    <span class="muted" id="fillScore"></span>
  </div>
</div>

<script src="<?=e(base_url().'/public/js/qs-drag-sort.js?v=7')?>"></script>
<script>
(function(){
  const root=document.getElementById('fillQuiz');
  const finish=document.getElementById('finishFillQuiz');
  const cards=[...document.querySelectorAll('.fill-quiz-card')];
  const settings=window.QSDragSort?.parseSettings(root);
  const checked=new Set();

  function speak(text){
    if(!window.speechSynthesis) return;
    if(window.qsSpeak)window.qsSpeak(text,'en-US');else{speechSynthesis.cancel();const u=new SpeechSynthesisUtterance(text);u.lang='en-US';speechSynthesis.speak(u);}
  }

  function renderSentence(card){
    const holder=card.querySelector('.fill-sentence');
    const template=holder.dataset.template||'';
    holder.innerHTML='';
    const parts=template.split('___');
    parts.forEach((part,i)=>{
      const span=document.createElement('span');
      span.textContent=part;
      holder.appendChild(span);
      if(i<parts.length-1){
        const gap=document.createElement('span');
        gap.className='fill-inline-gap';
        gap.textContent='_____';
        gap.dataset.empty='1';
        gap.dataset.gapIndex=String(i);
        gap.tabIndex=0;
        gap.setAttribute('aria-label','Пропуск '+(i+1));
        holder.appendChild(gap);
      }
    });
    return holder;
  }

  function syncChecks(){
    if(finish) finish.disabled=cards.some(card=>!checked.has(card.dataset.itemId));
    cards.forEach(card=>{
      const b=card.querySelector('[data-check-fill]');
      if(b && !checked.has(card.dataset.itemId)) b.disabled=!String(card.dataset.answer||'').trim();
    });
  }

  cards.forEach(card=>{
    const holder=renderSentence(card);
    const template=holder.dataset.template||'';
    let gaps=[...holder.querySelectorAll('.fill-inline-gap')];
    const mode=card.dataset.mode;

    function updateAnswerFromGaps(){
      if(!gaps.length){ card.dataset.answer=''; syncChecks(); return; }
      const vals=gaps.map(g=>{
        if(g.tagName==='INPUT') return g.value.trim();
        const tile=g.querySelector('.fill-draggable');
        if(tile) return (tile.textContent||'').trim();
        return String(g.dataset.value||'').trim();
      });
      if(gaps.length===1){
        card.dataset.answer=vals[0]||'';
      }else{
        card.dataset.answer=vals.every(v=>v!=='') ? vals.join(' | ') : '';
      }
      syncChecks();
    }

    card.querySelector('.fill-speak')?.addEventListener('click',()=>speak(template.replace(/___/g,'...')));

    if(mode==='type' || !card.querySelector('.fill-option, .fill-draggable')){
      gaps=gaps.map((gap,idx)=>{
        const input=document.createElement('input');
        input.className='fill-inline-input';
        input.placeholder=gaps.length>1?('пропуск '+(idx+1)):'введіть';
        input.setAttribute('aria-label','Введіть пропущене слово');
        gap.replaceWith(input);
        input.addEventListener('input',updateAnswerFromGaps);
        input.addEventListener('change',updateAnswerFromGaps);
        return input;
      });
      holder.dataset.inlineInput='1';
    }else if(mode==='drag'){
      window.QSDragSort?.mountSlots({
        root: card,
        slotSelector: '.fill-inline-gap',
        bankSelector: '.fill-drag-options',
        tileSelector: '.fill-draggable',
        settings,
        disabled: () => card.dataset.checked==='1',
        onChange: () => updateAnswerFromGaps()
      });
    }else if(mode==='choice'){
      let activeIdx=0;
      const syncActive=()=>gaps.forEach((g,idx)=>g.classList.toggle('is-active-slot',gaps.length>1 && idx===activeIdx));
      syncActive();
      gaps.forEach((gap,idx)=>{
        gap.addEventListener('click',()=>{
          if(card.dataset.checked==='1') return;
          if(gaps.length>1 && gap.dataset.value && activeIdx===idx){
            gap.dataset.value='';gap.textContent='_____';gap.dataset.empty='1';gap.classList.remove('is-filled');
            updateAnswerFromGaps();
          }
          activeIdx=idx;syncActive();
        });
      });
      card.querySelectorAll('.fill-option').forEach(btn=>{
        btn.addEventListener('click',()=>{
          if(card.dataset.checked==='1') return;
          const target=gaps[activeIdx]||gaps[0];
          if(!target) return;
          const val=btn.dataset.value||'';
          target.dataset.value=val;
          target.textContent=val;
          target.dataset.empty='0';
          target.classList.add('is-filled');
          if(gaps.length===1){
            card.querySelectorAll('.fill-option').forEach(x=>x.classList.toggle('is-selected',x===btn));
          }else{
            const nextEmpty=gaps.findIndex((x,i)=>i>activeIdx && !x.dataset.value);
            activeIdx=nextEmpty!==-1 ? nextEmpty : (gaps.findIndex(x=>!x.dataset.value)!==-1 ? gaps.findIndex(x=>!x.dataset.value) : (activeIdx+1)%gaps.length);
            syncActive();
          }
          updateAnswerFromGaps();
        });
      });
    }

    const button=card.querySelector('[data-check-fill]');
    const feedback=card.querySelector('[data-check-feedback]');
    button?.addEventListener('click',async()=>{
      const answer=String(card.dataset.answer||'').trim();
      if(!answer){feedback.hidden=false;feedback.textContent=gaps.length>1?'Заповніть усі пропуски.':'Спочатку введіть або оберіть відповідь.';return;}
      button.disabled=true;button.textContent='Перевіряємо…';
      const fd=new FormData();
      fd.append('csrf','<?=e(csrf())?>');
      fd.append('mode','fill');
      fd.append('quiz_id',String(root.dataset.quizId));
      fd.append('item_id',card.dataset.itemId);
      fd.append('answer',answer);
      try{
        const r=await fetch(root.dataset.checkUrl,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
        const d=await r.json();
        if(!r.ok||!d.ok)throw new Error(d.error||'Перевірка не вдалася');
        checked.add(card.dataset.itemId);
        card.dataset.checked='1';
        feedback.hidden=false;
        feedback.className='fill-feedback exercise-check-feedback '+(d.correct?'is-correct':'is-wrong');
        feedback.textContent=d.correct?'✅ Правильно':'❌ Неправильно. Правильна відповідь: '+d.correct_answer;
        card.querySelectorAll('button,input').forEach(x=>x.disabled=true);
        button.textContent='Перевірено';
        syncChecks();
      }catch(e){
        button.disabled=false;
        button.textContent='✓ Перевірити результат';
        feedback.hidden=false;
        feedback.textContent=e.message;
      }
    });
  });

  syncChecks();

  document.getElementById('finishFillQuiz').addEventListener('click',()=>{
    const payload=cards.map(card=>({
      id:Number(card.dataset.itemId),
      answer:String(card.dataset.answer||'').trim()
    }));
    const form=document.createElement('form');
    form.method='post';
    form.action='<?=url('attempt-save/'.$quiz['id'])?>';
    form.innerHTML='<input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="mode" value="fill"><input type="hidden" name="answers">';
    form.elements.answers.value=JSON.stringify(payload);
    document.body.appendChild(form);
    form.submit();
  });
})();
</script>
