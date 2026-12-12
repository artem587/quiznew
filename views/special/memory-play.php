<?php
$displayCards=$cards;
foreach($displayCards as $i=>&$cardRow)$cardRow['display_number']=(int)($cardRow['display_number']??$cardRow['card_number']??($i+1));
unset($cardRow);
?>
<div class="section-title">
  <div>
    <span class="eyebrow">ЗАКРИТІ КАРТКИ</span>
    <h1><?=e($set['title'])?></h1>
    <p class="muted">На закритій стороні видно тільки номер. Відкрийте картку, щоб виконати завдання або переглянути інформацію.</p>
  </div>
</div>

<div class="qs-inline-actions" id="memoryBoardTools" style="margin-bottom:10px" hidden><button type="button" class="btn ghost" id="toggleMemoryReorder">🔀 Режим перестановки карток</button><span class="muted" id="memoryReorderHint" hidden>Перетягуйте картки або натисніть дві картки, щоб поміняти їх місцями (вміст і відповіді зберігаються).</span></div>
<div class="memory-game-grid" id="memoryGameGrid" data-interaction-settings="<?=e(json_encode(qs_interaction_settings_for_row($set ?? [], 'memory'), JSON_UNESCAPED_UNICODE))?>">
<?php foreach($displayCards as $c):
  $rawType=(string)($c['content_type']??'info');
  $cardType=$rawType==='question'?'question':($rawType==='task'?'task':'info');
  $options=$cardType==='question'?json_decode((string)($c['options_json']??'[]'),true):[];if(!is_array($options))$options=[];
  $taskType=(string)($c['task_type']??'');$taskPayload=json_decode((string)($c['task_json']??'{}'),true);if(!is_array($taskPayload))$taskPayload=[];
  $displayText=trim((string)($c['text_content']??''))!==''?(string)$c['text_content']:(string)($c['question_text']??'');
  $taskEncoded=json_encode($taskPayload,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT);
?>
  <div class="memory-card-closed qs-memory-card" data-card data-card-id="<?=e($c['id'])?>" data-display-number="<?=e($c['display_number'])?>" data-content-type="<?=e($cardType)?>" data-task-type="<?=e($taskType)?>" data-task-payload="<?=e($taskEncoded?:'{}')?>" data-viewed="0" aria-label="Відкрити картку номер <?=e($c['display_number'])?>">
    <span class="memory-card-back" aria-hidden="true"><span class="closed-card-pattern"></span><span class="closed-card-number"><?=e($c['display_number'])?></span></span>
    <span class="memory-face">
      <?php if($cardType==='question'): ?>
        <span class="memory-question-content">
          <span class="eyebrow">ПИТАННЯ</span>
          <h3><?=e($c['question_text']??'')?></h3>
          <?php if(!empty($c['image_path'])): ?><img src="<?=e(asset_url($c['image_path']))?>" alt="" class="memory-card-image"><?php endif; ?>
          <span class="memory-question-options"><?php foreach($options as $optionIndex=>$option): ?><button type="button" class="btn ghost memory-card-answer" data-answer-index="<?=e($optionIndex)?>"><?=e($option)?></button><?php endforeach; ?></span>
          <span class="muted memory-answer-state" aria-live="polite">Оберіть один варіант відповіді.</span>
        </span>
      <?php elseif($cardType==='task'): ?>
        <span class="memory-question-content memory-task-card-content" data-memory-task>
          <span class="eyebrow">ЗАВДАННЯ</span>
          <h3><?=e($c['question_text']??'')?></h3>
          <?php if(!empty($c['image_path'])): ?><img src="<?=e(asset_url($c['image_path']))?>" alt="" class="memory-card-image"><?php endif; ?>
          <?php if(!empty($c['audio_url'])): ?><audio controls preload="none" src="<?=e(asset_url($c['audio_url']))?>"></audio><?php endif; ?>
          <div class="memory-task-mount"></div><span class="muted memory-answer-state" aria-live="polite">Виконайте завдання та збережіть відповідь.</span>
        </span>
      <?php else: ?>
        <?php if(!empty($c['image_path'])): ?><img src="<?=e(asset_url($c['image_path']))?>" alt="" class="memory-card-image"><?php endif; ?>
        <?php if(trim($displayText)!==''): ?><b><?=e($displayText)?></b><?php endif; ?>
        <?php if(!empty($c['audio_url'])): ?><audio controls preload="none" src="<?=e(asset_url($c['audio_url']))?>"></audio><?php endif; ?>
        <?php if(trim($displayText)!==''): ?><button type="button" class="btn ghost speak-card" data-text="<?=e($displayText)?>">🔊 Озвучити</button><?php endif; ?>
      <?php endif; ?>
    </span>
  </div>
<?php endforeach; ?>
</div>
<div class="qs-inline-actions" style="margin-top:20px"><button type="button" class="btn primary" id="finishMemory">Завершити</button><a class="btn ghost" href="<?=url('course/'.$set['course_id'])?>">← Повернутися до курсу</a></div>

<script src="<?=e(base_url().'/public/js/qs-drag-sort.js?v=7')?>"></script>
<script>
const memoryStyle=document.createElement('style');
memoryStyle.textContent=`
.memory-fullscreen-overlay{position:fixed!important;inset:0!important;z-index:2147483647!important;isolation:isolate;display:flex;align-items:center;justify-content:center;box-sizing:border-box;padding:max(12px,env(safe-area-inset-top)) max(12px,env(safe-area-inset-right)) max(12px,env(safe-area-inset-bottom)) max(12px,env(safe-area-inset-left));background:rgba(8,10,22,.9);backdrop-filter:blur(5px);overscroll-behavior:contain}
.memory-fullscreen-panel{position:relative;width:min(100%,1000px);max-height:min(92dvh,1000px);min-height:min(360px,82dvh);overflow:auto;overscroll-behavior:contain;box-sizing:border-box;border:1px solid var(--line);border-radius:14px;background:var(--surface);color:var(--ink);box-shadow:0 28px 90px rgba(0,0,0,.42);display:flex;flex-direction:column;align-items:stretch;justify-content:flex-start;text-align:center;padding:clamp(24px,5vw,58px)}
.memory-fullscreen-heading{display:flex;align-items:center;justify-content:center;min-height:40px;margin:0 42px 12px;color:var(--accent);font-size:clamp(16px,2vw,21px);font-weight:950;letter-spacing:.02em}
.memory-fullscreen-panel .memory-face{display:flex!important;position:static!important;visibility:visible!important;opacity:1!important;transform:none!important;flex-direction:column;align-items:center;justify-content:center;gap:16px;width:100%;height:auto!important;min-height:240px;background:transparent!important;color:var(--ink)!important}
.memory-fullscreen-panel b,.memory-fullscreen-panel h3{font-size:clamp(1.25rem,3.5vw,2.5rem);white-space:pre-wrap;overflow-wrap:anywhere;color:var(--ink)}
.memory-fullscreen-panel .memory-card-image{max-width:min(90%,700px);max-height:38vh;object-fit:contain}
.memory-fullscreen-close{position:absolute;right:12px;top:12px;z-index:5;min-width:42px;min-height:42px}
.memory-question-content{width:min(100%,760px);display:flex;flex-direction:column;align-items:center;gap:14px;padding-top:32px}
.memory-question-content h3{margin:0}.memory-task-mount{display:grid;gap:7px;width:100%;}
.memory-question-options{width:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.memory-question-options .memory-card-answer{min-height:52px;white-space:normal}
.memory-card-answer.is-selected{outline:3px solid var(--accent,#6558e8);background:var(--accent-soft,#eceaff)}
.memory-answer-state{margin:0}
.memory-task-line{max-width:100%;font-size:clamp(18px,2.5vw,25px);line-height:1.55;white-space:pre-wrap;overflow-wrap:anywhere}
.memory-task-bank,.memory-task-zone{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;width:100%;min-height:58px;padding:12px;border:1px dashed var(--line);border-radius:8px;background:var(--surface-soft)}
.memory-task-zone:empty:before{content:attr(data-placeholder);align-self:center;color:var(--muted);font-size:13px}
.memory-task-tile{min-width:42px;min-height:44px;padding:8px 12px;border:1px solid var(--line);border-radius:8px;background:var(--surface);color:var(--ink);font-weight:800;cursor:grab;touch-action:none;user-select:none}
.memory-task-submit{min-height:48px;width:min(100%,360px)}
.memory-fill-input{width:min(100%,400px);padding:13px;border:1px solid var(--line);border-radius:8px;background:var(--surface);color:var(--ink);font:inherit}.memory-task-tile.dragging{opacity:.3}.memory-task-drag-ghost{pointer-events:none!important;opacity:.95!important;box-shadow:0 14px 30px rgba(0,0,0,.25)!important}
@media(max-width:600px){.memory-fullscreen-overlay{padding:8px}.memory-fullscreen-panel{width:100%;max-height:calc(100dvh - 16px);min-height:min(78dvh,640px);padding:54px 16px 18px;border-radius:12px}.memory-fullscreen-heading{margin:0 28px 10px}.memory-question-options{grid-template-columns:1fr}.memory-task-bank,.memory-task-zone{gap:6px;padding:9px}.memory-task-tile{min-width:36px;min-height:40px;padding:7px 9px}}
`;
document.head.appendChild(memoryStyle);

const safeJson=value=>{try{return JSON.parse(value||'{}')}catch(_){return {}}};
function memoryBuildTask(card,face){
 const type=card.dataset.taskType,task=safeJson(card.dataset.taskPayload),mount=face.querySelector('.memory-task-mount'),state=face.querySelector('.memory-answer-state');if(!mount)return;
 const saved=safeJson(card.dataset.taskAnswer||'{}');
 const setAnswer=(value)=>{card.dataset.taskAnswer=JSON.stringify(value);state.textContent='Відповідь збережено. Її буде перевірено після натискання «Завершити».';};
 const memGrid=document.getElementById('memoryGameGrid');
 const memSettings=window.QSDragSort?.parseSettings(memGrid);
 if(type==='fill'){
   const tpl=String(task.sentence_template||'');
   const parts=tpl.split(/\{\{blank\}\}|_{3,}/gi);
   const blankCount=Math.max(1, parts.length-1);
   const options=Array.isArray(task.options)?task.options.map(String):[];
   const manual=!!task.allow_manual||options.length===0;
   const savedParts=String(saved.value||'').split('|').map(s=>s.trim());
   if(blankCount>1 && !manual && options.length){
     const line=document.createElement('p');line.className='memory-task-line';
     const gapEls=[];
     parts.forEach((p,idx)=>{
       line.appendChild(document.createTextNode(p));
       if(idx<parts.length-1){
         const g=document.createElement('span');g.className='fill-inline-gap';g.textContent='_____';g.dataset.empty='1';g.tabIndex=0;
         line.appendChild(g);gapEls.push(g);
       }
     });
     const bank=document.createElement('div');bank.className='memory-task-bank';
     options.forEach(opt=>{const tile=document.createElement('button');tile.type='button';tile.className='memory-task-tile fill-draggable';tile.textContent=opt;bank.appendChild(tile);});
     const submit=document.createElement('button');submit.type='button';submit.className='btn primary memory-task-submit';submit.textContent='Зберегти відповідь';
     mount.append(line,bank,submit);
     const slotCtrl=window.QSDragSort?.mountSlots({root:mount,slotSelector:'.fill-inline-gap',bankSelector:'.memory-task-bank',tileSelector:'.fill-draggable',settings:memSettings});
     submit.addEventListener('click',()=>{
       const vals=gapEls.map(g=>g.querySelector('.fill-draggable')?.textContent?.trim()||'');
       if(vals.some(v=>!v)){state.textContent='Заповніть усі пропуски.';return;}
       setAnswer({type:'fill',value:vals.join(' | ')});
     });
     return slotCtrl||null;
   }
   const sentence=document.createElement('p');sentence.className='memory-task-line';sentence.textContent=tpl.replace(/\{\{blank\}\}|_{3,}/gi,'________');mount.appendChild(sentence);
   if(blankCount>1 && manual){
     const inputs=[];
     for(let bi=0;bi<blankCount;bi++){
       const inp=document.createElement('input');inp.type='text';inp.className='memory-fill-input';inp.maxLength=200;inp.placeholder='Пропуск '+(bi+1);inp.value=savedParts[bi]||'';
       mount.appendChild(inp);inputs.push(inp);
     }
     const submit=document.createElement('button');submit.type='button';submit.className='btn primary memory-task-submit';submit.textContent='Зберегти відповідь';submit.addEventListener('click',()=>{const vals=inputs.map(x=>x.value.trim());if(vals.some(v=>!v)){state.textContent='Заповніть усі пропуски.';return;}setAnswer({type:'fill',value:vals.join(' | ')});});mount.appendChild(submit);
     return null;
   }
   const input=document.createElement('input');input.type='text';input.className='memory-fill-input';input.maxLength=200;input.placeholder='Введіть пропущене слово';
   if(manual){input.value=String(saved.value||'');mount.appendChild(input);}
   if(options.length){const list=document.createElement('span');list.className='memory-question-options';options.forEach(option=>{const button=document.createElement('button');button.type='button';button.className='btn ghost memory-card-answer';button.textContent=option;button.addEventListener('click',()=>{input.value=option;list.querySelectorAll('button').forEach(b=>b.classList.toggle('is-selected',b===button));});if(saved.value===option)button.classList.add('is-selected');list.appendChild(button);});mount.appendChild(list);if(!manual){input.type='hidden';mount.appendChild(input);}}
   const submit=document.createElement('button');submit.type='button';submit.className='btn primary memory-task-submit';submit.textContent='Зберегти відповідь';submit.addEventListener('click',()=>{const value=String(input.value||'').trim();if(!value){state.textContent='Оберіть або введіть слово.';return;}setAnswer({type:'fill',value});});mount.appendChild(submit);
 }else if(type==='sentence'||type==='letters'){
   const source=type==='sentence'?(Array.isArray(task.tokens)?task.tokens:[]):(Array.isArray(task.letters)?task.letters:[]);
   const items=source.map(x=>({id:String(x.id||''),text:String(x.text||'')})).filter(x=>x.id&&x.text);
   if(items.length<2){state.textContent='У цьому завданні немає елементів для складання.';return;}
   const zone=document.createElement('div');zone.className='memory-task-zone';zone.dataset.placeholder=type==='sentence'?'Перетягніть слова сюди у правильному порядку':'Перетягніть літери сюди у правильному порядку';zone.setAttribute('aria-label',type==='sentence'?'Складене речення':'Складене слово');
   const bank=document.createElement('div');bank.className='memory-task-bank';bank.setAttribute('aria-label','Перемішані елементи');
   const restored=Array.isArray(saved.ids)?saved.ids.map(String):[];
   const ordered=[...items];
   if(!memSettings||memSettings.shuffle_on_start!==false){for(let i=ordered.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[ordered[i],ordered[j]]=[ordered[j],ordered[i]];}}
   const nodes=new Map();
   ordered.forEach(item=>{const tile=document.createElement('button');tile.type='button';tile.className='memory-task-tile';tile.textContent=item.text;tile.dataset.itemId=item.id;tile.draggable=false;tile.setAttribute('aria-label',`Елемент ${item.text}`);nodes.set(item.id,tile);bank.appendChild(tile);});
   restored.forEach(id=>{const tile=nodes.get(id);if(tile)zone.appendChild(tile);});
   const submit=document.createElement('button');submit.type='button';submit.className='btn primary memory-task-submit';submit.textContent='Зберегти відповідь';
   const update=()=>{
     zone.querySelectorAll(':scope > .memory-task-tile').forEach(tile=>{tile.classList.add('is-in-answer');tile.setAttribute('aria-pressed','true');});
     bank.querySelectorAll(':scope > .memory-task-tile').forEach(tile=>{tile.classList.remove('is-in-answer');tile.setAttribute('aria-pressed','false');});
     const used=zone.querySelectorAll(':scope > .memory-task-tile').length;state.textContent=`Зібрано елементів: ${used} / ${items.length}. Перетягуйте плитки, щоб змінити їхній порядок; натискання повертає елемент назад.`;submit.disabled=used!==items.length;submit.textContent=used===items.length?'Зберегти відповідь':`Зберегти відповідь (${used}/${items.length})`;
   };
   // QSDragSort owns the click/tap fallback as well as pointer dragging.
   submit.addEventListener('click',()=>{const ids=[...zone.querySelectorAll(':scope > .memory-task-tile')].map(x=>x.dataset.itemId);if(ids.length!==items.length){state.textContent='Перемістіть усі слова/літери до поля відповіді.';return;}setAnswer({type,ids});});
   mount.append(zone,bank,submit);
   const dragController=window.QSDragSort?.mountPointer({root:mount,zoneSelector:'.memory-task-zone,.memory-task-bank',tileSelector:'.memory-task-tile',settings:memSettings,onChange:update});
   update();
   return dragController||null;
 }else{state.textContent='Цей тип завдання поки не підтримується.';}
}

function openMemoryCard(card){
  if(document.querySelector('.memory-fullscreen-overlay'))return;
  card.dataset.viewed='1';
  const overlay=document.createElement('div');overlay.className='memory-fullscreen-overlay';
  overlay.setAttribute('role','presentation');
  const panel=document.createElement('section');panel.className='memory-fullscreen-panel';
  panel.setAttribute('role','dialog');panel.setAttribute('aria-modal','true');panel.setAttribute('tabindex','-1');
  const number=Math.max(1,Number(card.dataset.displayNumber)||1);
  const heading=document.createElement('h2');heading.className='memory-fullscreen-heading';heading.textContent=`Картка №${number}`;heading.id='memory-fullscreen-heading';
  panel.setAttribute('aria-labelledby',heading.id);
  const previousOverflow=document.body.style.overflow;
  const previousFocus=document.activeElement;
  let closed=false;
  let taskDrag=null;
  const onKey=e=>{if(e.key==='Escape')close();};
  const close=()=>{
    if(closed)return;closed=true;
    taskDrag?.destroy?.();
    document.removeEventListener('keydown',onKey);
    document.body.style.overflow=previousOverflow;
    overlay.remove();
    if(previousFocus&&typeof previousFocus.focus==='function'){try{previousFocus.focus({preventScroll:true});}catch(_){previousFocus.focus();}}
  };
  const closeButton=document.createElement('button');closeButton.type='button';closeButton.className='btn primary memory-fullscreen-close';closeButton.textContent='✕';closeButton.setAttribute('aria-label','Закрити картку');closeButton.addEventListener('click',close);
  const face=card.querySelector('.memory-face').cloneNode(true);
  panel.append(heading,face,closeButton);overlay.appendChild(panel);
  overlay.addEventListener('click',e=>{if(e.target===overlay)close();});
  if(card.dataset.contentType==='question'){
    const selected=card.dataset.selectedAnswer;
    face.querySelectorAll('.memory-card-answer').forEach(btn=>{
      if(btn.dataset.answerIndex===selected)btn.classList.add('is-selected');
      btn.addEventListener('click',()=>{card.dataset.selectedAnswer=btn.dataset.answerIndex;face.querySelectorAll('.memory-card-answer').forEach(x=>x.classList.toggle('is-selected',x===btn));const state=face.querySelector('.memory-answer-state');if(state)state.textContent='Відповідь збережено. Можете змінити вибір до завершення.';});
    });
    const state=face.querySelector('.memory-answer-state');if(state&&selected!==undefined)state.textContent='Ви вже обрали відповідь. За потреби змініть її.';
  }else if(card.dataset.contentType==='task')taskDrag=memoryBuildTask(card,face);
  if(!face.textContent.trim()&&!face.querySelector('img,audio,input,button')){const empty=document.createElement('p');empty.className='memory-card-text';empty.textContent='У цій картці поки немає вмісту.';face.appendChild(empty);}
  document.body.style.overflow='hidden';
  document.addEventListener('keydown',onKey);
  document.body.appendChild(overlay);
  requestAnimationFrame(()=>{try{closeButton.focus({preventScroll:true});}catch(_){closeButton.focus();}});
}

const memGridEl=document.getElementById('memoryGameGrid');
const memBoardSettings=window.QSDragSort?.parseSettings(memGridEl);
const boardTools=document.getElementById('memoryBoardTools');
const toggleReorderBtn=document.getElementById('toggleMemoryReorder');
const reorderHint=document.getElementById('memoryReorderHint');
let reorderMode=false, swapFirst=null, boardDrag=null;

function renumberMemoryBoard(){
  if(!memBoardSettings?.shuffle_renumber) return;
  [...memGridEl.querySelectorAll('[data-card]')].forEach((c,idx)=>{
    const num=idx+1;
    c.dataset.displayNumber=String(num);
    const numEl=c.querySelector('.closed-card-number');
    if(numEl) numEl.textContent=String(num);
    c.setAttribute('aria-label','Відкрити картку номер '+num);
  });
}

if(boardTools && memBoardSettings && (memBoardSettings.allow_reorder || memBoardSettings.allow_swap)){
  boardTools.hidden=false;
  toggleReorderBtn?.addEventListener('click',()=>{
    reorderMode=!reorderMode;
    toggleReorderBtn.classList.toggle('is-active',reorderMode);
    toggleReorderBtn.textContent=reorderMode?'✓ Завершити перестановку':'🔀 Режим перестановки карток';
    if(reorderHint) reorderHint.hidden=!reorderMode;
    if(swapFirst){swapFirst.classList.remove('is-swap-source');swapFirst=null;}
    if(reorderMode){
      boardDrag=window.QSDragSort?.mountPointer({
        root:memGridEl,
        zoneSelector:'#memoryGameGrid',
        tileSelector:'[data-card]',
        settings:{...memBoardSettings,allow_cross_zone:false,allow_return:false},
        showControls:false,
        onChange:()=>renumberMemoryBoard()
      });
    }else{
      boardDrag?.destroy?.();
      boardDrag=null;
    }
  });
}

document.querySelectorAll('[data-card]').forEach(card=>{
  card.setAttribute('tabindex','0');card.setAttribute('role','button');
  card.addEventListener('click',e=>{
    if(e.target.closest('audio')||e.target.closest('.speak-card'))return;
    if(reorderMode){
      if(!swapFirst){swapFirst=card;card.classList.add('is-swap-source');return;}
      if(swapFirst===card){card.classList.remove('is-swap-source');swapFirst=null;return;}
      window.QSDragSort?.swapNodes(swapFirst,card);
      swapFirst.classList.remove('is-swap-source');swapFirst=null;
      renumberMemoryBoard();
      return;
    }
    openMemoryCard(card);
  });
  card.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();card.click();}});
});

document.addEventListener('click',e=>{
  const speak=e.target.closest('.speak-card');if(!speak)return;e.stopPropagation();
  const t=speak.dataset.text;if(t&&'speechSynthesis'in window){if(window.qsSpeak)window.qsSpeak(t,'en-US');else{speechSynthesis.cancel();const u=new SpeechSynthesisUtterance(t);u.lang='en-US';speechSynthesis.speak(u)}}
});

document.getElementById('finishMemory')?.addEventListener('click',()=>{
  const payload=[...document.querySelectorAll('[data-card]')].map(card=>({
    id:Number(card.dataset.cardId),
    answer:card.dataset.contentType==='question'?(card.dataset.selectedAnswer??'-1'):card.dataset.contentType==='task'?(card.dataset.taskAnswer||''):(card.dataset.viewed==='1'?'1':'0')
  }));
  const form=document.createElement('form');form.method='post';form.action='<?=url('attempt-save/'.$set['id'])?>';
  form.innerHTML='<input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="mode" value="memory"><input type="hidden" name="answers">';
  form.elements.answers.value=JSON.stringify(payload);document.body.appendChild(form);form.submit();
});
</script>
