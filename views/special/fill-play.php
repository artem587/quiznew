<div class="page-head">
<div>
<span class="eyebrow">ВСТАВКА СЛОВА</span>
<h1><?=e($item['quiz_title'])?></h1>
<p class="muted">Завдання <?=$position?> з <?=$total?></p>
</div>
</div>
<div class="card game-play-card" id="fillPlayCard" data-interaction-settings="<?=e(json_encode(qs_interaction_settings_for_row($item ?? [], 'fill'), JSON_UNESCAPED_UNICODE))?>">
<div class="audio-tools">
<?php if(!empty($item['audio_url'])):?><audio controls preload="none" src="<?=e(base_url().'/'.$item['audio_url'])?>"></audio><?php endif;?>
<button type="button" class="btn ghost" id="speakFill">🔊 Озвучити</button>
</div>
<?php if(!empty($item['image_path'])): ?><div class="editor-image-wrap"><img class="editor-image" src="<?=e(asset_url((string)$item['image_path']))?>" alt=""></div><?php endif; ?>
<h2 id="fillSentenceHolder" data-template="<?=e($item['sentence_template'])?>"><?=e($item['sentence_template'])?></h2>
<?php $mode=$item['answer_mode']??'choice'; ?>
<div id="fill-result" class="flash" hidden></div>

<?php if($mode==='choice'): ?>
<div class="option-grid">
<?php foreach($options as $o):?><button type="button" class="btn ghost option-btn" data-value="<?=e($o['option_text'])?>"><?=e($o['option_text'])?></button><?php endforeach;?>
</div>
<button type="button" class="btn primary" id="checkChoice" style="margin-top:12px" hidden>Перевірити</button>
<?php elseif($mode==='drag'): ?>
<p class="muted">Перетягніть відповідь у пропуск або натисніть на пропуск і слово. Можна замінювати вже вставлені варіанти.</p>
<div id="dragOptions" class="qs-word-zone"><?php foreach($options as $o):?><div class="qs-word fill-draggable" draggable="false"><?=e($o['option_text'])?></div><?php endforeach;?></div>
<div id="dragAnswerFallback" class="qs-word-zone fill-inline-gap" style="margin-top:12px;min-height:58px" hidden></div>
<div class="actions" style="margin-top:12px"><button type="button" class="btn primary" id="checkDrag">Перевірити</button></div>
<?php else: ?>
<div id="typedFallbackWrap">
  <input id="typedAnswer" class="input" placeholder="Введіть слово">
</div>
<button type="button" class="btn primary" id="checkTyped" style="margin-top:10px">Перевірити</button>
<?php endif; ?>

<div class="qs-inline-actions" style="margin-top:18px">
<?php if($prevId):?><a class="btn ghost" href="<?=url('fill-play/'.$prevId)?>">← Назад</a><?php else: ?><span></span><?php endif;?>
<?php if($nextId):?><a class="btn primary" href="<?=url('fill-play/'.$nextId)?>">Далі →</a><?php else: ?><a class="btn primary" href="<?=url('course/'.$item['course_id'])?>">Завершити</a><?php endif;?>
</div>
</div>
<script src="<?=e(base_url().'/public/js/qs-drag-sort.js?v=7')?>"></script>
<script>
(()=>{
 const card=document.getElementById('fillPlayCard');
 const holder=document.getElementById('fillSentenceHolder');
 const template=holder?.dataset.template||'';
 const mode=<?=json_encode($mode)?>;
 const result=document.getElementById('fill-result');
 const quizId=<?= (int)($item['quiz_id']??0) ?>, itemId=<?= (int)$item['id'] ?>;
 const checkUrl=<?=json_encode(url('exercise-check'))?>, csrf=<?=json_encode(csrf())?>;
 const settings=window.QSDragSort?.parseSettings(card);

 let gaps=[];
 if(holder && template.includes('___')){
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
       gaps.push(gap);
     }
   });
 }

 let selected='';
 let checking=false, verified=false;
 const optionButtons=[...document.querySelectorAll('.option-btn')];
 const checkButtons=[document.getElementById('checkTyped'),document.getElementById('checkDrag'),document.getElementById('checkChoice')].filter(Boolean);

 function collectGapAnswer(){
   if(!gaps.length) return selected;
   const vals=gaps.map(g=>{
     if(g.tagName==='INPUT') return g.value.trim();
     const tile=g.querySelector('.fill-draggable');
     if(tile) return (tile.textContent||'').trim();
     return String(g.dataset.value||'').trim();
   });
   if(gaps.length===1) return vals[0]||'';
   return vals.every(v=>v!=='') ? vals.join(' | ') : '';
 }

 if(mode==='choice'){
   if(gaps.length>1){
     const checkChoiceBtn=document.getElementById('checkChoice');
     if(checkChoiceBtn) checkChoiceBtn.hidden=false;
     let activeIdx=0;
     const syncChoiceActive=()=>gaps.forEach((g,idx)=>g.classList.toggle('is-active-slot',idx===activeIdx));
     syncChoiceActive();
     gaps.forEach((g,idx)=>g.addEventListener('click',()=>{
       if(verified) return;
       if(g.dataset.value && activeIdx===idx){
         g.dataset.value='';g.textContent='_____';g.dataset.empty='1';g.classList.remove('is-filled');
       }
       activeIdx=idx;syncChoiceActive();
     }));
     optionButtons.forEach(button=>button.addEventListener('click',()=>{
       if(verified) return;
       const g=gaps[activeIdx]||gaps[0];
       if(!g) return;
       const val=button.dataset.value||'';
       g.dataset.value=val;g.textContent=val;g.dataset.empty='0';g.classList.add('is-filled');
       const nextEmpty=gaps.findIndex((x,i)=>i>activeIdx && !x.dataset.value);
       activeIdx=nextEmpty!==-1 ? nextEmpty : (gaps.findIndex(x=>!x.dataset.value)!==-1 ? gaps.findIndex(x=>!x.dataset.value) : (activeIdx+1)%gaps.length);
       syncChoiceActive();
       selected=collectGapAnswer();
     }));
     document.getElementById('checkChoice')?.addEventListener('click',()=>verify(collectGapAnswer()));
   }else{
     optionButtons.forEach(button=>button.addEventListener('click',()=>{
       const val=button.dataset.value||'';
       if(gaps[0]){gaps[0].dataset.value=val;gaps[0].textContent=val;gaps[0].dataset.empty='0';gaps[0].classList.add('is-filled');}
       selected=val;
       optionButtons.forEach(x=>x.classList.toggle('is-selected',x===button));
       verify(selected);
     }));
   }
 }else if(mode==='drag'){
   const bank=document.getElementById('dragOptions');
   const fallback=document.getElementById('dragAnswerFallback');
   if(!gaps.length && fallback){
     fallback.hidden=false;
     gaps=[fallback];
   }
   if(bank && gaps.length){
     window.QSDragSort?.mountSlots({
       root: card,
       slotSelector: '.fill-inline-gap',
       bankSelector: '#dragOptions',
       tileSelector: '.fill-draggable',
       settings,
       disabled: () => checking || verified,
       onChange: () => { selected = collectGapAnswer(); }
     });
   }
   document.getElementById('checkDrag')?.addEventListener('click',()=>verify(collectGapAnswer()));
 }else{
   const typed=document.getElementById('typedAnswer');
   const wrap=document.getElementById('typedFallbackWrap');
   if(gaps.length){
     if(wrap) wrap.hidden=true;
     gaps=gaps.map((g,idx)=>{
       const inp=document.createElement('input');
       inp.className='fill-inline-input';
       inp.placeholder='пропуск '+(idx+1);
       inp.setAttribute('aria-label','Пропуск '+(idx+1));
       g.replaceWith(inp);
       inp.addEventListener('input',()=>{selected=collectGapAnswer();});
       return inp;
     });
   }else if(typed){
     typed.addEventListener('input',()=>{selected=typed.value.trim();});
   }
   document.getElementById('checkTyped')?.addEventListener('click',()=>verify(gaps.length?collectGapAnswer():(typed?.value||'')));
 }

 document.getElementById('speakFill')?.addEventListener('click',()=>{
   if(window.qsSpeak)window.qsSpeak(template,'en-US');
   else if(window.speechSynthesis){speechSynthesis.cancel();const u=new SpeechSynthesisUtterance(template);u.lang='en-US';speechSynthesis.speak(u);}
 });

 async function verify(answer){
   const value=String(answer||'').trim();
   if(!value){result.hidden=false;result.textContent=gaps.length>1?'Заповніть усі пропуски перед перевіркою.':'Спочатку введіть або оберіть відповідь.';return;}
   if(checking||verified)return;
   checking=true;
   [...optionButtons,...checkButtons].forEach(x=>x.disabled=true);
   card.querySelectorAll('input').forEach(x=>x.disabled=true);
   result.hidden=false;result.textContent='Перевіряємо…';
   const fd=new FormData();fd.append('csrf',csrf);fd.append('mode','fill');fd.append('quiz_id',String(quizId));fd.append('item_id',String(itemId));fd.append('answer',value);
   try{
     const response=await fetch(checkUrl,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
     const data=await response.json();
     if(!response.ok||!data.ok)throw new Error(data.error||'Перевірка не вдалася.');
     verified=true;
     result.textContent=data.correct?'✅ Правильно!':'❌ Неправильно. Правильна відповідь: '+data.correct_answer;
     result.classList.toggle('is-correct',!!data.correct);result.classList.toggle('is-wrong',!data.correct);
     if(checkButtons.length)checkButtons.forEach(x=>x.textContent='Перевірено');
   }catch(error){
     result.textContent=error.message;
     [...optionButtons,...checkButtons].forEach(x=>x.disabled=false);
     card.querySelectorAll('input').forEach(x=>x.disabled=false);
   }finally{checking=false;}
 }
})();
</script>
