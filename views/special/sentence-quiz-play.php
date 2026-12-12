<div class="page-head"><div><span class="eyebrow">ПЕРЕМІШАНІ СЛОВА</span><h1><?=e($quiz['title'])?></h1><p class="muted">Усі речення на одній сторінці · <?=count($items)?> завдань</p></div></div>
<form class="stack" id="sentenceQuiz" data-check-url="<?=e(url('exercise-check'))?>" data-quiz-id="<?=(int)$quiz['id']?>" data-interaction-settings="<?=e(json_encode(qs_interaction_settings_for_row($quiz ?? [], 'sentence'), JSON_UNESCAPED_UNICODE))?>">
<?php foreach($items as $i=>$item):?><div class="card sq-item" data-item-id="<?=e($item['id'])?>"><div class="question-number"><?=($i+1)?></div><?php if(!empty($item['image_path'])): ?><div class="editor-image-wrap"><img class="editor-image" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""></div><?php endif; ?><?php if(trim((string)$item['prompt'])!==''):?><p class="muted"><?=e($item['prompt'])?></p><?php endif;?><div class="sq-bank qs-word-zone"><?php foreach($item['words'] as $w):?><div class="qs-word" draggable="true"><?=e($w['word_text'])?></div><?php endforeach;?></div><h3>Ваше речення</h3><div class="sq-answer qs-word-zone"></div><div class="exercise-check-row"><button type="button" class="btn primary sq-check-question" data-check-sentence disabled>✓ Перевірити результат</button><span class="flash sq-feedback exercise-check-feedback" data-check-feedback hidden role="status" aria-live="polite"></span></div></div><?php endforeach;?>
<div class="qs-inline-actions"><button type="button" class="btn primary" id="finishSentenceQuiz" disabled>Завершити</button><span id="sentenceScore" class="muted"></span></div>
</form>
<script src="<?=e(base_url().'/public/js/qs-drag-sort.js?v=7')?>"></script>
<script>
(()=>{
 const formRootEl=document.getElementById('sentenceQuiz');
 const settings=window.QSDragSort?.parseSettings(formRootEl);
 document.querySelectorAll('.sq-item').forEach(item=>{
  const bank=item.querySelector('.sq-bank');
  // Fisher–Yates: кожен окремий елемент слова залишається в цьому запитанні лише один раз.
  const words=[...bank.querySelectorAll('.qs-word')];
  if(!settings||settings.shuffle_on_start!==false){
    for(let i=words.length-1;i>0;i--){
      const j=Math.floor(Math.random()*(i+1));
      [words[i],words[j]]=[words[j],words[i]];
    }
    words.forEach(w=>bank.appendChild(w));
  }
  window.QSDragSort?.mountPointer({root:item,zoneSelector:'.qs-word-zone',tileSelector:'.qs-word',settings,onChange:()=>sync()});
 });
 const items=[...document.querySelectorAll('.sq-item')],formRoot=document.getElementById('sentenceQuiz'),finish=document.getElementById('finishSentenceQuiz');
 const checked=new Set();
 const answerFor=item=>[...item.querySelector('.sq-answer').children].map(x=>x.textContent.trim()).join(' ');
 function sync(){finish.disabled=items.some(x=>!checked.has(x.dataset.itemId));items.forEach(item=>{const b=item.querySelector('[data-check-sentence]');if(b&&!checked.has(item.dataset.itemId))b.disabled=!answerFor(item).trim();});}
 items.forEach(item=>{
  const button=item.querySelector('[data-check-sentence]'),feedback=item.querySelector('[data-check-feedback]');
  item.addEventListener('click',()=>setTimeout(sync,0));
  button?.addEventListener('click',async()=>{const answer=answerFor(item);if(!answer.trim())return;button.disabled=true;button.textContent='Перевіряємо…';const fd=new FormData();fd.append('csrf','<?=e(csrf())?>');fd.append('mode','sentence');fd.append('quiz_id',String(formRoot.dataset.quizId));fd.append('item_id',item.dataset.itemId);fd.append('answer',answer);
   try{const r=await fetch(formRoot.dataset.checkUrl,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.error||'Перевірка не вдалася');checked.add(item.dataset.itemId);item.dataset.checked='1';feedback.hidden=false;feedback.classList.add(d.correct?'is-correct':'is-wrong');feedback.textContent=d.correct?'✓ Правильно':'✕ Неправильно. Правильний варіант: '+d.correct_answer;item.querySelectorAll('.qs-word').forEach(w=>{w.draggable=false;w.style.pointerEvents='none'});button.textContent='Перевірено';sync();}
   catch(e){button.disabled=false;button.textContent='✓ Перевірити результат';feedback.hidden=false;feedback.textContent=e.message;}
  });
 });sync();
 document.getElementById('finishSentenceQuiz').onclick=()=>{
  const payload=[...document.querySelectorAll('.sq-item')].map(item=>({
    id:Number(item.dataset.itemId),
    answer:answerFor(item)
  }));
  const form=document.createElement('form');form.method='post';form.action='<?=url('attempt-save/'.$quiz['id'])?>';
  form.innerHTML='<input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="mode" value="sentence"><input type="hidden" name="answers">';
  form.elements.answers.value=JSON.stringify(payload);document.body.appendChild(form);form.submit();
 };
})();
</script>
