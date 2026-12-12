<div class="live-player-page" data-id="<?=$game['id']?>">
<div class="live-player-bar"><b>🎮 QuizSpace Live</b><span><?=e($player['avatar'])?> <?=e($player['nickname'])?></span><span id="player-team" class="live-player-team"></span><b id="player-score"><?=$player['score']?></b></div>
<main id="player-stage">
  <section id="screen-question" class="player-screen"><div id="question-content" class="live-wait">👀 Ви в грі. Чекаємо, поки ведучий почне.</div></section>
  <section id="screen-feedback" class="player-screen hidden" aria-live="assertive"><div id="feedback-icon" class="status-icon"></div><h2 id="feedback-title">Результат</h2><div id="points-awarded" class="points-pop hidden">+0</div></section>
  <section id="screen-leaderboard" class="player-screen hidden"><div class="live-intermission-kicker">ПРОМІЖНИЙ РЕЙТИНГ</div><h2>Після питання</h2><div id="round-award" class="live-round-award" aria-live="polite"></div><h3>Ваше місце: <span id="current-rank">—</span></h3><p>Всього балів: <span id="total-score">0</span></p><div id="mini-leaderboard-list"></div><p id="intermission-countdown" class="muted"></p></section>
  <section id="screen-podium" class="player-screen hidden"><h2 class="podium-title">Победители квиза!</h2><div class="podium-wrapper"><div class="podium-step step-2"><div class="podium-player" id="podium-user-2">-</div><div class="podium-pillar">2</div></div><div class="podium-step step-1"><div class="podium-crown">👑</div><div class="podium-player" id="podium-user-1">-</div><div class="podium-pillar">1</div></div><div class="podium-step step-3"><div class="podium-player" id="podium-user-3">-</div><div class="podium-pillar">3</div></div></div><p class="podium-my-score">Ваш результат: <b id="final-score">0</b></p></section>
</main></div>

<script src="<?=e(base_url().'/public/js/qs-drag-sort.js?v=7')?>"></script>
<script>document.body.classList.add('live-player-mode');
(()=>{
 const root=document.querySelector('.live-player-page'),id=root.dataset.id,api='<?=url('live-player-api')?>/'+id;
 let liveCsrf='<?=csrf()?>';
 const stage=document.getElementById('player-stage'),questionScreen=document.getElementById('screen-question'),questionContent=document.getElementById('question-content'),feedback=document.getElementById('screen-feedback'),leaderboard=document.getElementById('screen-leaderboard'),podiumScreen=document.getElementById('screen-podium'),scoreEl=document.getElementById('player-score'),feedbackTitle=document.getElementById('feedback-title'),feedbackIcon=document.getElementById('feedback-icon'),pointsEl=document.getElementById('points-awarded');
 let current=-1,answered=false,flowLock=false,finished=false,finishedScreenRendered=false,lastScore=Number(scoreEl.textContent||0),feedbackTimer=null,intermissionQuestion=-1,relayWaitRendered=false,lateJoinWaitRendered=false,lastBoardSignature='',liveDragController=null;
 const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
 const questionImage=q=>q&&q.image_url?`<img class="live-player-question-image" src="${esc(mediaUrl(q.image_url))}" alt="Зображення до питання" loading="lazy">`:'';
 const mediaUrl=(src)=>{const s=String(src||'');if(!s)return '';if(/^https?:\/\//i.test(s))return s;return '<?=e(base_url())?>/'+s.replace(/^\/+/,'');};
const shapeNames=['circle','square','triangle','diamond','hexagon','star'],shapeGlyphs=['●','■','▲','◆','⬡','★'],palette=['red','blue','green','purple','orange','teal'];
 function visual(a,qid,i=0){let x=(Number(i)+Number(qid||0))%shapeNames.length;return {shape:shapeNames[x],glyph:shapeGlyphs[x],color:palette[Number(i)%palette.length]}}
 function showOnly(el){[questionScreen,feedback,leaderboard,podiumScreen].forEach(x=>x.classList.add('hidden'));el.classList.remove('hidden')}
 function updateScore(score){lastScore=Number(score)||0;scoreEl.textContent=lastScore}
 function showAnswerError(message){let node=questionContent.querySelector('.live-answer-error');if(!node){node=document.createElement('p');node.className='live-answer-error';node.setAttribute('role','alert');questionContent.appendChild(node);}node.textContent=String(message||'Не вдалося надіслати відповідь. Спробуйте ще раз.');}
 function enableLivePointerDrag(item,onDrop){
   // One Pointer Events path for mouse, pen and touch. Native browser dragging and
   // page scrolling are disabled only while this interactive tile is being dragged.
   item.style.touchAction='none';
   item.style.userSelect='none';
   item.style.webkitUserSelect='none';
   let state=null,ghost=null,suppressClickUntil=0;
   const cleanup=()=>{
     item.classList.remove('dragging');
     if(ghost){ghost.remove();ghost=null;}
   };
   const detach=()=>{
     window.removeEventListener('pointermove',move,true);
     window.removeEventListener('pointerup',finish,true);
     window.removeEventListener('pointercancel',cancel,true);
   };
   const move=e=>{
     if(!state||e.pointerId!==state.pointerId)return;
     const dx=e.clientX-state.startX,dy=e.clientY-state.startY;
     if(!state.moved&&Math.hypot(dx,dy)<4)return;
     state.moved=true;
     if(e.cancelable)e.preventDefault();
     if(!ghost){
       const rect=item.getBoundingClientRect();
       ghost=item.cloneNode(true);
       ghost.classList.add('live-tile-ghost');
       Object.assign(ghost.style,{position:'fixed',left:'0',top:'0',zIndex:'999999',pointerEvents:'none',width:rect.width+'px',height:rect.height+'px',margin:'0',boxSizing:'border-box'});
       document.body.appendChild(ghost);
       item.classList.add('dragging');
     }
     ghost.style.transform=`translate3d(${e.clientX-state.offsetX}px,${e.clientY-state.offsetY}px,0)`;
   };
   const finish=e=>{
     if(!state||e.pointerId!==state.pointerId)return;
     const moved=state.moved;
     state=null;
     if(moved){
       suppressClickUntil=Date.now()+350;
       try{onDrop(item,e.clientX,e.clientY,e);}catch(error){console.error('Live drag drop failed',error);}
     }
     cleanup();detach();
   };
   const cancel=e=>{
     if(!state||e.pointerId!==state.pointerId)return;
     state=null;cleanup();detach();
   };
   item.addEventListener('dragstart',e=>e.preventDefault());
   item.addEventListener('click',e=>{
     if(Date.now()<suppressClickUntil){e.preventDefault();e.stopImmediatePropagation();}
   },true);
   item.addEventListener('pointerdown',e=>{
     if(answered||flowLock||finished||state||e.isPrimary===false||(typeof e.button==='number'&&e.button!==0))return;
     const rect=item.getBoundingClientRect();
     state={pointerId:e.pointerId,startX:e.clientX,startY:e.clientY,offsetX:e.clientX-rect.left,offsetY:e.clientY-rect.top,moved:false};
     try{item.setPointerCapture(e.pointerId);}catch(_){}
     window.addEventListener('pointermove',move,{capture:true,passive:false});
     window.addEventListener('pointerup',finish,true);
     window.addEventListener('pointercancel',cancel,true);
   },{passive:false});
   item.addEventListener('lostpointercapture',e=>{if(state&&e.pointerId===state.pointerId)cancel(e);});
 }

 function answerButtons(q){return q.answers.map((a,i)=>{let v=visual(a,q.id,i);return `<button type="button" class="choice live-answer-choice live-visual-answer live-shape-${v.shape} live-color-${v.color}" data-a="${a.id}"><span class="live-shape-glyph" aria-hidden="true">${v.glyph}</span><span class="live-answer-text">${esc(a.answer_text)}${a.image_url?`<img class="choice-image" src="${esc(mediaUrl(a.image_url))}" alt="" loading="lazy">`:''}</span></button>`}).join('')}
 function renderTileQuestion(q,remaining){
   const tiles=(Array.isArray(q.letter_tiles)?q.letter_tiles:[]).map((value,index)=>({text:String(value),index}));
   if(!tiles.length){
     questionContent.innerHTML=`<div class="player-question live-full-question"><h1>${esc(q.prompt)}</h1><p class="live-answer-error" role="alert">У цьому питанні немає блоків для відповіді. Повідомте вчителя.</p></div>`;
     return;
   }
   const renderTile=tile=>`<button type="button" draggable="false" class="live-letter-tile letters-tile" aria-pressed="false" data-tile="${tile.index}" data-tile-uid="tile-${tile.index}">${esc(tile.text)}</button>`;
   questionContent.innerHTML=`<div class="card quiz-question step-question live-normal-card"><div class="quiz-question-heading"><div class="question-number">${q.number}</div><div class="quiz-progress">Питання ${q.number} з ${window.__liveTotal||''}</div><div class="player-timer live-timer-pill">${Math.ceil(remaining)} с</div></div><h3 class="quiz-question-prompt live-player-question-prompt">${esc(q.prompt)}</h3>${questionImage(q)}<div class="letters-answer-label"><span>ВАША ВІДПОВІДЬ</span><small>Перетягуйте сюди літери у правильному порядку або натискайте на них</small></div><div class="live-tiles-zone live-tiles-answer letters-answer-zone" data-live-answer data-placeholder="Ваша відповідь з’явиться тут" aria-label="Зона відповіді"></div><div class="letters-tiles-label"><span>ПЕРЕМІШАНІ ЛІТЕРИ</span><small>Перетягніть у відповідь</small></div><div class="live-tiles-zone live-tiles-bank letters-tile-bank" data-live-bank aria-label="Доступні блоки">${tiles.map(renderTile).join('')}</div><button type="button" class="btn primary live-letters-submit">Перевірити відповідь</button></div>`;
   const bank=questionContent.querySelector('[data-live-bank]');
   const zone=questionContent.querySelector('[data-live-answer]');
   const submit=questionContent.querySelector('.live-letters-submit');
   const isComplete=()=>bank.children.length===0&&zone.children.length===tiles.length;
   const update=()=>{
     zone.querySelectorAll(':scope > .live-letter-tile').forEach(tile=>{tile.classList.add('is-in-answer');tile.setAttribute('aria-pressed','true');});
     bank.querySelectorAll(':scope > .live-letter-tile').forEach(tile=>{tile.classList.remove('is-in-answer');tile.setAttribute('aria-pressed','false');});
     submit.disabled=false;
     submit.setAttribute('aria-disabled','false');
     submit.dataset.complete=isComplete()?'1':'0';
     submit.textContent=isComplete()?'Перевірити відповідь':`Перевірити відповідь (${zone.children.length}/${tiles.length})`;
   };
   // QSDragSort owns tile click/tap and pointer dragging. A second click handler
   // can undo a move on some browsers, making the tile appear to lose its text.
   liveDragController?.destroy?.();
   liveDragController=window.QSDragSort?.mountPointer({
     root:questionContent,
     zoneSelector:'.letters-answer-zone,.letters-tile-bank',
     tileSelector:'.live-letter-tile',
     settings:q.interaction_settings||null,
     disabled:()=>answered||flowLock||finished,
     onChange:update
   })||null;
   update();
   submit.onclick=()=>{
     if(answered||flowLock)return;
     if(!isComplete()){showAnswerError('Перемістіть усі блоки до поля відповіді. Можна перетягувати їх або натискати на кожен блок.');return;}
     const assembled=[...zone.children].map(node=>node.textContent||'').join(q.answer_mode==='words'?' ':'').trim();
     if(!assembled){showAnswerError('Спочатку перемістіть блоки до поля відповіді.');return;}
     answer({text:assembled});
   };
 }
 function renderMatchingQuestion(q,remaining){
   if(Array.isArray(q.matching_left)&&Array.isArray(q.matching_right)){
     const left=[...q.matching_left],right=[...q.matching_right],mapping={};
     const savedMapping=q.matching_state&&q.matching_state.mapping&&typeof q.matching_state.mapping==='object'?q.matching_state.mapping:{};
     const image=(src)=>src?`<img class="live-pair-image" src="${esc(mediaUrl(src))}" alt="" loading="lazy">`:'';
     const label=item=>item.prompt??item.answer_text??'';
     const leftMarkup=left.map(item=>`<button type="button" class="match-card question-block live-pair-item live-pair-left" data-side="left" data-pair-id="${esc(item.id)}"><span class="match-grip" aria-hidden="true">⠿</span><span class="match-card-content live-pair-content">${image(item.image_url)}<span>${esc(label(item))}</span></span><small class="live-pair-status">Оберіть відповідь</small></button>`).join('');
     const rightMarkup=right.map(item=>`<button type="button" class="match-card answer-block live-pair-item live-pair-right" data-side="right" data-pair-id="${esc(item.id)}"><span class="match-grip" aria-hidden="true">⠿</span><span class="match-card-content live-pair-content">${image(item.image_url)}<span>${esc(label(item))}</span></span></button>`).join('');
     questionContent.innerHTML=`<div class="card quiz-question step-question live-normal-card live-pairs-question"><div class="quiz-question-heading"><div class="question-number">${q.number}</div><div class="quiz-progress">Питання ${q.number} з ${window.__liveTotal||''}</div><div class="player-timer live-timer-pill">${Math.ceil(remaining)} с</div></div><h3 class="quiz-question-prompt live-player-question-prompt">${esc(q.prompt||'Зіставте всі пари')}</h3>${questionImage(q)}<p class="muted">Натисніть на елемент у першій колонці, а потім на відповідний елемент у другій. Також можна перетягувати картки мишкою або пальцем.</p><div class="matching-game live-pairs-grid"><section class="matching-column live-pairs-column"><div class="matching-column-title">Питання</div>${leftMarkup}</section><section class="matching-column live-pairs-column"><div class="matching-column-title">Відповіді</div>${rightMarkup}</section></div><div class="live-pairs-progress" aria-live="polite">Зіставлено: <b data-pairs-count>0 / ${left.length}</b></div><button type="button" class="btn primary live-pairs-submit" disabled>Перевірити всі пари</button></div>`;
     const leftNodes=[...questionContent.querySelectorAll('.live-pair-left')],rightNodes=[...questionContent.querySelectorAll('.live-pair-right')],submit=questionContent.querySelector('.live-pairs-submit'),countNode=questionContent.querySelector('[data-pairs-count]');
     let selectedLeft=null,selectedRight=null,saveChain=Promise.resolve(),saveError=null;
     const leftById=new Map(left.map(item=>[String(item.id),item]));const rightById=new Map(right.map(item=>[String(item.id),item]));
     Object.entries(savedMapping).forEach(([leftId,rightId])=>{if(leftById.has(String(leftId))&&rightById.has(String(rightId))&&!Object.values(mapping).includes(String(rightId)))mapping[String(leftId)]=String(rightId);});
     const update=()=>{
       leftNodes.forEach(node=>{const key=String(node.dataset.pairId),rightId=mapping[key],status=node.querySelector('.live-pair-status');node.classList.toggle('is-paired',!!rightId);node.classList.toggle('is-selected',selectedLeft===key);if(status)status.textContent=rightId?`↔ ${label(rightById.get(String(rightId))||{})} · натисніть, щоб змінити`:'Оберіть відповідь';});
       rightNodes.forEach(node=>{const key=String(node.dataset.pairId);node.classList.toggle('is-paired',Object.values(mapping).includes(key));node.classList.toggle('is-selected',selectedRight===key);});
       const count=Object.keys(mapping).length;countNode.textContent=`${count} / ${left.length}`;submit.disabled=count===0;submit.textContent=count===left.length?'Перевірити всі пари':`Перевірити ${count} із ${left.length}`;
     };
     const persist=()=>{
       const snapshot={...mapping};
       saveError=null;
       saveChain=saveChain.catch(()=>{}).then(()=>postBoardAction('matching_save',{mapping:JSON.stringify(snapshot)}));
       saveChain=saveChain.catch(error=>{saveError=error;showAnswerError('Не вдалося зберегти прогрес зіставлення: '+error.message);});
       return saveChain;
     };
     const assign=(leftId,rightId)=>{
       leftId=String(leftId);rightId=String(rightId);
       if(!leftById.has(leftId)||!rightById.has(rightId))return;
       Object.keys(mapping).forEach(key=>{if(key===leftId||String(mapping[key])===rightId)delete mapping[key];});
       mapping[leftId]=rightId;selectedLeft=null;selectedRight=null;update();persist();
     };
     const handleTap=node=>{
       if(answered||flowLock)return;
       const id=String(node.dataset.pairId),side=node.dataset.side;
       if(side==='left'){
         if(mapping[id]&&!selectedRight){delete mapping[id];selectedLeft=id;update();persist();return;}
         if(selectedRight){assign(id,selectedRight);return;}
         selectedLeft=id;selectedRight=null;
       }else{
         if(selectedLeft){assign(selectedLeft,id);return;}
         selectedRight=id;selectedLeft=null;
       }
       update();
     };
     [...leftNodes,...rightNodes].forEach(node=>{
       node.addEventListener('click',()=>handleTap(node));
       enableLivePointerDrag(node,(dragged,x,y)=>{
         const hit=document.elementFromPoint(x,y)?.closest?.('.live-pair-item');
         if(!hit||hit===dragged||hit.dataset.side===dragged.dataset.side)return;
         if(dragged.dataset.side==='left')assign(dragged.dataset.pairId,hit.dataset.pairId);else assign(hit.dataset.pairId,dragged.dataset.pairId);
       });
     });
     submit.onclick=async()=>{if(answered||flowLock)return;if(!Object.keys(mapping).length){showAnswerError('Спочатку створіть хоча б одну пару.');return;}submit.disabled=true;try{await saveChain;if(saveError)throw saveError;answer({text:JSON.stringify({mapping})});}catch(error){submit.disabled=false;showAnswerError('Не вдалося зберегти прогрес. '+error.message);}};
     update();return;
   }
   // Compatibility for legacy, one-prompt Live matching questions.
   const options=[...(q.answers||[])].sort(()=>Math.random()-.5);
   const left=`<button type="button" class="live-pair-item live-pair-left" data-legacy-prompt><span class="live-pair-content">${questionImage(q)}<span>${esc(q.prompt||'Питання')}</span></span><small class="live-pair-status">Оберіть відповідь</small></button>`;
   const right=options.map(a=>`<button type="button" class="live-pair-item live-pair-right" data-legacy-answer="${esc(a.id)}"><span class="live-pair-content">${a.image_url?`<img class="live-pair-image" src="${esc(mediaUrl(a.image_url))}" alt="" loading="lazy">`:''}<span>${esc(a.answer_text)}</span></span></button>`).join('');
   questionContent.innerHTML=`<div class="card quiz-question step-question live-normal-card live-pairs-question live-single-pair-question"><div class="quiz-question-heading"><div class="question-number">${q.number}</div><div class="quiz-progress">Питання ${q.number} з ${window.__liveTotal||''}</div><div class="player-timer live-timer-pill">${Math.ceil(remaining)} с</div></div><h3 class="quiz-question-prompt live-player-question-prompt">Зіставте питання з відповіддю</h3><p class="muted">Оберіть відповідний блок у правій колонці або перетягніть його до питання.</p><div class="live-pairs-grid"><section class="live-pairs-column"><h3>Питання</h3>${left}</section><section class="live-pairs-column"><h3>Відповіді</h3>${right}</section></div><div class="live-pairs-progress" aria-live="polite">Зіставлено: <b data-single-match-count>0 / 1</b></div><button type="button" class="btn primary live-pairs-submit" disabled>Підтвердити пару</button></div>`;
   const promptNode=questionContent.querySelector('[data-legacy-prompt]'),answerNodes=[...questionContent.querySelectorAll('[data-legacy-answer]')],submit=questionContent.querySelector('.live-pairs-submit'),countNode=questionContent.querySelector('[data-single-match-count]');let selected=null;
   const choose=node=>{if(!node||answered||flowLock)return;selected=node;answerNodes.forEach(item=>item.classList.toggle('is-selected',item===node));promptNode.classList.add('is-selected');const status=promptNode.querySelector('.live-pair-status');if(status)status.textContent=`↔ ${node.querySelector('.live-pair-content span:last-child')?.textContent||''}`;countNode.textContent='1 / 1';submit.disabled=false;};
   answerNodes.forEach(node=>{node.addEventListener('click',()=>choose(node));enableLivePointerDrag(node,(dragged,x,y)=>{const target=document.elementFromPoint(x,y)?.closest?.('[data-legacy-prompt]');if(target)choose(dragged);});});
   submit.onclick=()=>{if(answered||flowLock)return;if(!selected){showAnswerError('Спочатку зіставте питання з відповіддю.');return;}answer(selected.dataset.legacyAnswer)};
 }
 async function postBoardAction(action,payload={}){
   const fd=new FormData();fd.append('csrf',liveCsrf);fd.append('game_action',action);Object.entries(payload).forEach(([key,value])=>fd.append(key,String(value)));
   const controller=new AbortController(),timeout=window.setTimeout(()=>controller.abort(),15000);
   try{const response=await fetch(api,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},signal:controller.signal});const data=await response.json().catch(()=>({}));if(data.csrf)liveCsrf=String(data.csrf);if(!response.ok||!data.ok)throw new Error(data.error||`HTTP ${response.status}`);if(typeof data.score!=='undefined')updateScore(data.score);return data;}finally{window.clearTimeout(timeout);}
 }
 function boardSignature(q){return JSON.stringify([q?.board_state,q?.find_pairs_cards,q?.closed_cards,q?.matching_state]);}
 async function refreshBoardQuestion(mode){
   try{const response=await fetch(api,{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});if(!response.ok)return;const data=await response.json();if(data.csrf)liveCsrf=String(data.csrf);if(data.question&&Number(data.question.id)===Number(current)&&data.question.board_mode===mode){updateScore(data.score);lastBoardSignature=boardSignature(data.question);renderQuestion(data.question,data.remaining);}}
   catch(error){console.warn('Live board refresh:',error);}
 }
 function renderFindPairsQuestion(q,remaining){
   const cards=Array.isArray(q.find_pairs_cards)?q.find_pairs_cards:[],state=q.board_state||{};let busy=false;
   const elapsed=Math.max(0,Math.floor(Number(q.time_limit||0)-Number(remaining||0)));
   const clockText=seconds=>String(Math.floor(seconds/60)).padStart(2,'0')+':'+String(seconds%60).padStart(2,'0');
     const tile=card=>{const revealed=!!(card.open||card.matched);return `<button type="button" class="pair-tile ${card.matched?'is-matched':''} ${revealed?'is-open':''}" data-pair-card="${esc(card.id)}" ${card.matched||busy||state.complete?'disabled':''} aria-label="${revealed?'Відкрита картка':'Закрита картка'}"><span class="pair-tile-inner"><span class="pair-tile-back">?</span><span class="pair-tile-face">${card.image_url?`<img src="${esc(mediaUrl(card.image_url))}" alt="" loading="lazy">`:''}${card.text?`<b>${esc(card.text)}</b>`:''}</span></span></button>`;};
   questionContent.innerHTML=`<div class="card quiz-question step-question live-normal-card live-find-pairs-question"><div class="quiz-question-heading"><div class="question-number">${q.number}</div><div class="quiz-progress">Питання ${q.number} з ${window.__liveTotal||''}</div><div class="player-timer live-timer-pill">${Math.ceil(remaining)} с</div></div><h3 class="quiz-question-prompt live-player-question-prompt">${esc(q.prompt||'Знайдіть однакові пари')}</h3>${questionImage(q)}<p class="muted">Відкривайте по дві картки. Знайдені пари залишаться відкритими.</p><div class="live-find-pairs-status pairs-status-bar card"><span>Знайдено пар: <b>${Number(state.found||0)} / ${Number(state.total||0)}</b></span><span>Ходи: <b>${Number(state.moves||0)}</b></span><span>Час: <b data-find-pairs-elapsed>${clockText(elapsed)}</b></span></div><div class="pairs-board live-find-pairs-grid">${cards.map(tile).join('')}</div>${state.complete?`<div class="live-board-complete" role="status">🎉 Усі пари знайдено!<strong class="live-points-total">+${Number(state.points_awarded||0)} балів</strong></div>`:''}</div>`;
   questionContent.querySelectorAll('[data-pair-card]').forEach(button=>button.addEventListener('click',async()=>{
     if(busy||button.disabled||state.complete)return;busy=true;questionContent.querySelectorAll('[data-pair-card]').forEach(b=>b.disabled=true);
     try{const result=await postBoardAction('find_pair_open',{card_id:button.dataset.pairCard});await refreshBoardQuestion('find_pairs');
       if(result.mismatch){window.setTimeout(async()=>{try{await postBoardAction('find_pair_close');await refreshBoardQuestion('find_pairs');}catch(error){showAnswerError(error.message);}},1050);}
       else if(result.matched){const note=document.createElement('p');note.className='live-board-toast';note.textContent='Правильна пара!';questionContent.appendChild(note);}
     }catch(error){showAnswerError(error.message||'Не вдалося відкрити картку.');await refreshBoardQuestion('find_pairs');}
     finally{busy=false;}
   }));
 }
 function showClosedCardModal(card,onClose=null,interactionSettings=null){
  let rawOptions=card?.options??[];
  if(typeof rawOptions==='string'){try{rawOptions=JSON.parse(rawOptions);}catch(_){rawOptions=[];}}
  const options=Array.isArray(rawOptions)?rawOptions.map(value=>String(value??'').trim()).filter(Boolean):[];
  const isTask=card?.content_type==='task';
  const isQuestion=card?.content_type==='question'||(!isTask&&options.length>0);
  const taskType=String(card?.task_type||'');
  const task=card?.task_payload&&typeof card.task_payload==='object'?card.task_payload:{};
  const overlay=document.createElement('div');overlay.className='memory-fullscreen-overlay';overlay.setAttribute('data-live-card-modal','');
  overlay.setAttribute('role','presentation');
  const panel=document.createElement('section');panel.className='memory-fullscreen-panel';panel.setAttribute('role','dialog');panel.setAttribute('aria-modal','true');panel.setAttribute('tabindex','-1');
  const cardNumber=Math.max(1,Number(card?.card_number)||1);
  const heading=document.createElement('div');heading.className='memory-fullscreen-heading';heading.id='memory-fullscreen-heading';heading.textContent=`Картка №${cardNumber}`;
  panel.setAttribute('aria-labelledby',heading.id);
  const face=document.createElement('div');face.className='memory-face';
  const content=document.createElement('div');content.className='memory-question-content';
  const state=document.createElement('p');state.className='muted memory-answer-state';state.setAttribute('aria-live','polite');
  let closed=false;
  let taskDrag=null;
  const previousBodyOverflow=document.body.style.overflow;
  const previousFocus=document.activeElement;
  const close=()=>{if(closed)return;closed=true;taskDrag?.destroy?.();document.removeEventListener('keydown',onKey);document.body.style.overflow=previousBodyOverflow;overlay.remove();if(previousFocus&&typeof previousFocus.focus==='function'){try{previousFocus.focus({preventScroll:true});}catch(_){previousFocus.focus();}}if(typeof onClose==='function')onClose();};
  const onKey=(e)=>{if(e.key==='Escape')close();};
  if(isQuestion||isTask){
    const prompt=String(card.question_text||'').trim();
    if(prompt){const heading=document.createElement('h3');heading.className='memory-question-prompt';heading.textContent=prompt;content.appendChild(heading);}
  }
  if(card.image_url){const img=document.createElement('img');img.className='memory-card-image';img.src=mediaUrl(card.image_url);img.alt='';content.appendChild(img);}
  if(card.audio_url){const audio=document.createElement('audio');audio.controls=true;audio.preload='none';audio.src=mediaUrl(card.audio_url);audio.setAttribute('aria-label','Аудіо картки');content.appendChild(audio);}
  if(!isQuestion&&!isTask&&card.text_content){const p=document.createElement('p');p.className='memory-card-text';p.textContent=card.text_content;content.appendChild(p);}

  const showCardAward=(correct,points)=>{
    state.hidden=true;
    const badge=document.createElement('div');
    badge.className='memory-card-award '+(correct?'is-earned':'is-not-earned');
    badge.textContent=correct?`+${Math.max(0,Number(points)||0)} балів`:'0 балів';
    content.appendChild(badge);
  };
  const showSavedResult=()=>{
    showCardAward(!!card.is_correct,Number(card.points)||0);
  };
  const submitTask=async(answerPayload,controls)=>{
    if(controls)controls.querySelectorAll('button,input').forEach(node=>node.disabled=true);
    try{
      const result=await postBoardAction('answer_closed_card',{card_id:card.id,answer_payload:JSON.stringify(answerPayload)});
      card.answered=true;card.is_correct=!!result.correct;card.correct_answer=result.correct_answer||'';card.answer_text=result.answer_text||'';card.points=Number(result.card_points??result.points??0)||0;
      showCardAward(card.is_correct,card.points);
    }catch(error){if(controls)controls.querySelectorAll('button,input').forEach(node=>node.disabled=false);state.textContent=error.message||'Не вдалося надіслати відповідь.';if(!content.contains(state))content.appendChild(state);}
  };

  if(isTask){
    if(card.answered){showSavedResult();}
    else if(taskType==='fill'){
      const template=String(task.sentence_template||'');
      const sentence=document.createElement('p');sentence.className='memory-fill-sentence';sentence.textContent=template.replace(/\{\{blank\}\}|_{3,}/gi,'________');content.appendChild(sentence);
      const answerWrap=document.createElement('div');answerWrap.className='memory-task-answer-wrap';
      const input=document.createElement('input');input.type='text';input.className='input memory-fill-input';input.maxLength=200;input.autocomplete='off';input.placeholder='Введіть пропущене слово';
      const taskOptions=Array.isArray(task.options)?task.options.map(String):[];
      const manual=!!task.allow_manual||taskOptions.length===0;
      if(manual){answerWrap.appendChild(input);}
      const choices=document.createElement('div');choices.className='memory-question-options memory-fill-options';
      taskOptions.forEach(option=>{
        const button=document.createElement('button');button.type='button';button.className='btn ghost memory-card-answer';button.textContent=option;
        button.addEventListener('click',()=>{input.value=option;choices.querySelectorAll('button').forEach(item=>item.classList.toggle('is-selected',item===button));});
        choices.appendChild(button);
      });
      if(taskOptions.length)answerWrap.appendChild(choices);
      const submit=document.createElement('button');submit.type='button';submit.className='btn primary memory-task-submit';submit.textContent='Перевірити відповідь';submit.disabled=false;
      submit.onclick=()=>{const value=String(input.value||'').trim();if(!value){state.textContent='Оберіть або введіть слово.';if(!content.contains(state))content.appendChild(state);return;}submitTask({type:'fill',value},answerWrap);};
      answerWrap.appendChild(submit);content.appendChild(answerWrap);
      state.textContent=manual?'Оберіть слово або введіть його вручну.':'Оберіть правильне слово зі списку.';content.appendChild(state);
    }else if(taskType==='sentence'||taskType==='letters'){
      const source=taskType==='sentence'?(Array.isArray(task.tokens)?task.tokens:[]):(Array.isArray(task.letters)?task.letters:[]);
      const items=source.map(item=>({id:String(item.id??''),text:String(item.text??'')})).filter(item=>item.id&&item.text);
      if(items.length<2){state.textContent='У цьому завданні немає елементів для складання. Повідомте викладача.';content.appendChild(state);}
      else{
        const bank=document.createElement('div');bank.className='memory-task-bank';bank.setAttribute('aria-label','Перемішані елементи');
        const zone=document.createElement('div');zone.className='memory-task-zone';zone.setAttribute('aria-label','Ваша відповідь');zone.dataset.placeholder=taskType==='sentence'?'Перетягніть слова сюди у правильному порядку':'Перетягніть літери сюди у правильному порядку';
        const shuffled=[...items];
        for(let i=shuffled.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[shuffled[i],shuffled[j]]=[shuffled[j],shuffled[i]];}
        const submit=document.createElement('button');submit.type='button';submit.className='btn primary memory-task-submit';submit.textContent='Перевірити відповідь';submit.disabled=true;
        const update=()=>{
          zone.querySelectorAll(':scope > .memory-task-tile').forEach(tile=>{tile.classList.add('is-in-answer');tile.setAttribute('aria-pressed','true');});
          bank.querySelectorAll(':scope > .memory-task-tile').forEach(tile=>{tile.classList.remove('is-in-answer');tile.setAttribute('aria-pressed','false');});
          const used=zone.querySelectorAll(':scope > .memory-task-tile').length;state.textContent=`Зібрано елементів: ${used} / ${items.length}. Перетягуйте плитки для зміни порядку; натискання повертає елемент назад.`;submit.disabled=used!==items.length;submit.textContent=used===items.length?'Перевірити відповідь':`Перевірити відповідь (${used}/${items.length})`;
        };
        shuffled.forEach(item=>{
          const tile=document.createElement('button');tile.type='button';tile.className='memory-task-tile';tile.textContent=item.text;tile.dataset.itemId=item.id;tile.draggable=false;bank.appendChild(tile);
        });
        submit.onclick=()=>{const ids=[...zone.querySelectorAll(':scope > .memory-task-tile')].map(tile=>tile.dataset.itemId);if(ids.length!==items.length){state.textContent='Перемістіть усі слова/літери до поля відповіді.';return;}submitTask({type:taskType,ids},content);};
        content.appendChild(zone);content.appendChild(bank);content.appendChild(submit);content.appendChild(state);
        taskDrag=window.QSDragSort?.mountPointer({root:content,zoneSelector:'.memory-task-zone,.memory-task-bank',tileSelector:'.memory-task-tile',settings:interactionSettings,onChange:update})||null;
        update();
      }
    }else{
      state.textContent='Цей тип завдання поки не підтримується у Live.';content.appendChild(state);
    }
  }else if(isQuestion){
    if(card.answered){showSavedResult();}
    else{
      state.textContent='Оберіть один варіант відповіді.';
      const opts=document.createElement('div');opts.className='memory-question-options';
      if(options.length<2){state.textContent='У цій картці не налаштовано щонайменше два варіанти відповіді. Повідомте викладача.';}
      options.forEach((option,index)=>{
        const b=document.createElement('button');b.type='button';b.className='btn ghost memory-card-answer';b.textContent=String(option);
        b.onclick=async()=>{
          if(b.disabled)return;opts.querySelectorAll('button').forEach(x=>x.disabled=true);
          try{
            const r=await postBoardAction('answer_closed_card',{card_id:card.id,answer_index:index});
            card.answered=true;card.is_correct=!!r.correct;card.correct_answer=r.correct_answer||'';card.answer_text=r.answer_text||option;card.points=Number(r.card_points??r.points??0)||0;
            b.classList.add('is-selected');showCardAward(card.is_correct,card.points);
          }catch(error){opts.querySelectorAll('button').forEach(x=>x.disabled=false);state.textContent=error.message||'Не вдалося надіслати відповідь.';}
        };
        opts.appendChild(b);
      });
      content.appendChild(opts);content.appendChild(state);
    }
  }
  if(!content.childNodes.length){const empty=document.createElement('p');empty.className='memory-card-text';empty.textContent='У цій картці поки немає вмісту.';content.appendChild(empty);}
  face.appendChild(content);panel.appendChild(heading);panel.appendChild(face);
  const x=document.createElement('button');x.type='button';x.className='btn ghost memory-fullscreen-close';x.textContent='✕';x.setAttribute('aria-label','Закрити картку');x.onclick=close;panel.appendChild(x);
  overlay.appendChild(panel);
  overlay.addEventListener('click',e=>{if(e.target===overlay)close();});
  document.addEventListener('keydown',onKey);
  document.body.style.overflow='hidden';
  document.body.appendChild(overlay);
  requestAnimationFrame(()=>{try{x.focus({preventScroll:true});}catch(_){x.focus();}});
  return close;
}
function renderClosedCardsQuestion(q,remaining){
  const cards=Array.isArray(q.closed_cards)?q.closed_cards:[],state=q.board_state||{},complete=!!state.complete;
  const grid=cards.map((c,i)=>{
    const done=c.answered?' is-done':'';
    const resultClass=c.answered?(c.is_correct?' is-correct':' is-wrong'):'';
    const disabled=complete?' is-disabled':'';
    const resultMark=c.answered?(c.is_correct?'<span class="memory-card-result-mark" aria-hidden="true">✓</span>':'<span class="memory-card-result-mark is-wrong" aria-hidden="true">×</span>'):'';
    const pointMark=c.answered&&c.is_correct&&Number(c.points)>0?`<span class="memory-card-earned-points">+${Number(c.points)} балів</span>`:'';
    return `<button type="button" class="memory-card-closed qs-memory-card${done}${resultClass}${disabled}" data-closed-card="${esc(c.id)}" data-content-type="closed" ${complete?'disabled':''} aria-label="Картка номер ${Number(c.card_number)||i+1}${c.answered?(c.is_correct?', правильно, +'+Number(c.points)+' балів':', відповідь неправильна'):''}" data-viewed="${c.viewed?'1':'0'}"><span class="memory-card-back" aria-hidden="true"><span class="closed-card-pattern"></span><span class="closed-card-number">${Number(c.card_number)||i+1}</span>${resultMark}${pointMark}</span></button>`;
  }).join('');
  const answersStatus=Number(state.question_count||0)>0?`<span>Відповіді: <b>${Number(state.answered_count||0)} / ${Number(state.question_count||0)}</b></span>`:'';
  // Closed-card results are shown on the individual card itself, not in a second
  // generic end-of-round result message.
  questionContent.innerHTML=`<div class="card quiz-question step-question live-normal-card live-closed-cards-question"><div class="quiz-question-heading"><div class="player-timer live-timer-pill">${Math.ceil(remaining)} с</div></div><div class="live-closed-cards-status"><span>Переглянуто: <b>${Number(state.opened_count||0)} / ${Number(state.total||0)}</b></span>${answersStatus}</div><div class="memory-game-grid">${grid}</div></div>`;
  questionContent.querySelectorAll('[data-closed-card]').forEach(el=>{
    if(complete)return;
    const cardId=el.dataset.closedCard;
    const existing=cards.find(c=>String(c.id)===String(cardId));
    const open=async()=>{
      if(el.dataset.busy==='1')return;el.dataset.busy='1';
      try{
        const r=await postBoardAction('open_closed_card',{card_id:cardId});
        const card=r.card||existing;
        if(!card)throw new Error('Картку не знайдено.');
        showClosedCardModal(card,async()=>{
          try{await postBoardAction('close_closed_card',{card_id:cardId});await refreshBoardQuestion('closed_cards');}
          catch(err){showAnswerError(err.message||'Не вдалося закрити картку.');}
        },q.interaction_settings||null);
      }catch(err){showAnswerError(err.message||'Не вдалося відкрити картку.');}
      finally{delete el.dataset.busy;}
    };
    el.addEventListener('click',event=>{event.preventDefault();event.stopPropagation();open();});
    el.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();open();}});
  });
}
function renderTextQuestion(q,remaining){questionContent.innerHTML=`<div class="card quiz-question step-question live-normal-card"><div class="quiz-question-heading"><div class="question-number">${q.number}</div><div class="quiz-progress">Питання ${q.number} з ${window.__liveTotal||''}</div><div class="player-timer live-timer-pill">${Math.ceil(remaining)} с</div></div><h3 class="quiz-question-prompt live-player-question-prompt">${esc(q.prompt)}</h3>${questionImage(q)}<label class="live-text-answer-label">Ваша відповідь<input type="text" class="input live-text-answer" maxlength="500" autocomplete="off" placeholder="Введіть відповідь"></label><button type="button" class="btn primary live-text-submit" disabled>Перевірити відповідь</button></div>`;const input=questionContent.querySelector('.live-text-answer'),submit=questionContent.querySelector('.live-text-submit');input.addEventListener('input',()=>submit.disabled=!input.value.trim());submit.onclick=()=>answer({text:input.value.trim()});}
 function renderQuestion(q,remaining){liveDragController?.destroy?.();liveDragController=null;showOnly(questionScreen);if(q.board_mode==='find_pairs'){renderFindPairsQuestion(q,remaining);return;}if(q.board_mode==='closed_cards'){renderClosedCardsQuestion(q,remaining);return;}if(['letters','words'].includes(q.answer_mode)){renderTileQuestion(q,remaining);return;}if(q.answer_mode==='matching'){renderMatchingQuestion(q,remaining);return;}if(q.answer_mode==='text'){renderTextQuestion(q,remaining);return;}questionContent.innerHTML=`<div class="card quiz-question step-question live-normal-card"><div class="quiz-question-heading"><div class="question-number">${q.number}</div><div class="quiz-progress">Питання ${q.number} з ${window.__liveTotal||''}</div><div class="player-timer live-timer-pill">${Math.ceil(remaining)} с</div></div><h3 class="quiz-question-prompt live-player-question-prompt">${esc(q.prompt)}</h3>${questionImage(q)}<div class="live-choice-list live-visual-grid">${answerButtons(q)}</div></div>`;questionScreen.querySelectorAll('.live-answer-choice').forEach(b=>b.onclick=()=>answer(b.dataset.a))}
 function renderLeaderboard(rank,total,ranking,roundPoints,teams=[],teamMode=false,myTeam=null,boardMode=''){const ownTeam=(teams||[]).find(t=>Number(t.id)===Number(myTeam?.id));document.getElementById('current-rank').textContent=teamMode?(teams.findIndex(t=>Number(t.id)===Number(myTeam?.id))+1||'—'):(rank??'—');document.getElementById('total-score').textContent=teamMode?Number(ownTeam?.score||0):(total??lastScore);const award=document.getElementById('round-award');const showRoundAward=boardMode!=='closed_cards';award.textContent=showRoundAward?`+${Number(roundPoints)||0} балів за питання`:'';award.style.display=showRoundAward?'':'none';award.classList.remove('animate');if(showRoundAward){void award.offsetWidth;award.classList.add('animate');}const list=document.getElementById('mini-leaderboard-list');list.innerHTML=teamMode?(teams||[]).map((t,i)=>{const possible=Math.max(1,(window.__liveTeamPlayMode==='relay'?1:Number(t.member_count||0))*Number(window.__liveTotal||1));const progress=Math.max(0,Math.min(100,Math.round(Number(t.response_count||0)/possible*100)));return `<div class="mini-rank-row ${Number(t.id)===Number(myTeam?.id)?'me':''}" style="--team-color:${esc(t.color)}"><b>#${i+1}</b><span>${esc(t.name)} · ${Number(t.member_count||0)} гравців · ${progress}%</span><strong>${Number(t.score)} б.</strong></div>`}).join(''):(ranking||[]).map((p,i)=>`<div class="mini-rank-row ${p.is_me?'me':''}"><b>#${i+1}</b><span>${esc(p.avatar||'')} ${esc(p.nickname)}</span><strong>${Number(p.score)}</strong></div>`).join('');showOnly(leaderboard)}
 function renderPodium(players,score,teams=[],teamMode=false){showOnly(questionScreen);if(teamMode){const top=(teams||[]).slice(0,3);questionContent.innerHTML=`<section class="card live-final-team-results"><div class="live-podium-cup">🏆</div><h1>Переможці командного змагання</h1>${top.map((t,i)=>`<div class="mini-rank-row"><b>${i+1===1?'🥇':i+1===2?'🥈':'🥉'}</b><span>${esc(t.name)}</span><strong>${Number(t.score)} балів</strong></div>`).join('')}</section>`;}else questionContent.innerHTML='<div class="live-wait live-wait-full">🏁 Гру завершено. Результати та відповіді переглядає вчитель.</div>';}
 const feedbackShownQuestions=new Set();
 function handlePlayerAnswerResponse(isCorrect,pointsAdded,rank,totalScore,ranking,correctCount=0,wrongCount=0){
   updateScore(totalScore);
   const responseKey=String(current);
   if(feedbackShownQuestions.has(responseKey))return;
   feedbackShownQuestions.add(responseKey);
   lastResponseQuestion=current;
   const partial=!isCorrect&&Number(correctCount)>0;
   feedbackIcon.textContent=isCorrect?'✓':(partial?'◐':'✕');
   feedbackTitle.textContent=isCorrect?'Правильно!':(partial?`Частково правильно: ${Number(correctCount)} пар`:'Неправильно!');
   pointsEl.classList.add('hidden');
   pointsEl.textContent=`+${Number(pointsAdded)||0} балів`;
   void pointsEl.offsetWidth;
   if(Number(pointsAdded)>0)pointsEl.classList.remove('hidden');
   showOnly(feedback);
   clearTimeout(feedbackTimer);
   feedbackTimer=setTimeout(()=>{
     showOnly(questionScreen);
     questionContent.innerHTML='<div class="live-wait live-wait-full">Відповідь прийнято. Чекайте наступного питання…</div>';
     flowLock=false;
   },1800);
 }
 let playerPollBusy=false,playerPollTimer=0,playerPollDelay=1200,lastResponseQuestion=-1;
 function schedulePlayerPoll(delay){window.clearTimeout(playerPollTimer);playerPollTimer=window.setTimeout(poll,delay);}
 function markConnectionError(message){
   if(!questionContent||!questionScreen||questionScreen.classList.contains('hidden'))return;
   let node=questionContent.querySelector('.live-poll-error');
   if(!node){node=document.createElement('p');node.className='live-poll-error muted';node.setAttribute('role','status');questionContent.appendChild(node);}
   node.textContent=message;
 }
 async function poll(){
   if(playerPollBusy||finished)return;
   playerPollBusy=true;
   let successful=false;
   try{
     const controller=new AbortController();
     const timeout=window.setTimeout(()=>controller.abort(),12000);
     let r;
     try{r=await fetch(api,{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'},signal:controller.signal});}
     finally{window.clearTimeout(timeout);}
     if(!r.ok)throw new Error(r.status===403?'Гравця не авторизовано. Спроба відновити участь…':'HTTP '+r.status);
     const d=await r.json();
     if(d.csrf)liveCsrf=String(d.csrf);
     successful=true;playerPollDelay=1200;
     questionContent?.querySelector('.live-poll-error')?.remove();
     window.__liveTotal=d.total||window.__liveTotal;
     window.__liveTeamPlayMode=d.team_play_mode||'parallel';
     if(d.status==='finished'){
       finished=true;flowLock=false;
       updateScore(d.team_mode==='teams'?(d.teams?.find(t=>Number(t.id)===Number(d.my_team?.id))?.score||d.score):d.score);
       if(!finishedScreenRendered){renderPodium(d.players,d.score,d.teams||[],d.team_mode==='teams');finishedScreenRendered=true;}
       return;
     }
     if(finished)return;
     if(d.phase==='intermission'){
       flowLock=false;clearTimeout(feedbackTimer);
       updateScore(d.team_mode==='teams'?(d.teams?.find(t=>Number(t.id)===Number(d.my_team?.id))?.score||0):d.score);
       const teamBadge=document.getElementById('player-team');if(teamBadge)teamBadge.textContent=d.my_team?'🏅 '+d.my_team.name:'';
       if(intermissionQuestion!==Number(d.current_question_id||0)){
         intermissionQuestion=Number(d.current_question_id||0);
         renderLeaderboard(d.rank,d.score,d.players,d.round_points,d.teams||[],d.team_mode==='teams',d.my_team,d.round_board_mode||'');
       }
       const countdown=document.getElementById('intermission-countdown');
       if(countdown)countdown.textContent=`Наступне питання через ${Math.max(0,Number(d.intermission_remaining)||0)} с`;
       return;
     }
     intermissionQuestion=-1;
     if(flowLock)return;
     if(d.status==='lobby'){
       const teamBadge=document.getElementById('player-team');
       if(teamBadge)teamBadge.textContent=d.team_mode==='teams'?(d.my_team?'🏅 '+d.my_team.name:'Команду визначає ведучий…'):'';
       showOnly(questionScreen);questionContent.innerHTML='<div class="live-wait live-wait-full">👀 Чекаємо початку гри…</div>';return;
     }
     if(!d.question)return;
     const teamBadge=document.getElementById('player-team');if(teamBadge)teamBadge.textContent=d.my_team?'🏅 '+d.my_team.name:'';
     if(d.joined_mid_game&&!d.can_answer){
       if(!lateJoinWaitRendered||current!==d.question.id){
         current=d.question.id;lateJoinWaitRendered=true;relayWaitRendered=false;showOnly(questionScreen);
         questionContent.innerHTML=`<div class="live-wait live-wait-full live-late-join-wait"><div class="live-q-count">ВИ ПРИЄДНАЛИСЯ ПІД ЧАС ГРИ</div><h2>Почнете з наступного питання</h2><p>Поточне питання вже розпочалося. Ваш результат зберігатиметься з наступного раунду.</p><div class="player-timer">${Math.ceil(d.remaining)} с</div></div>`;
       }else{const t=questionScreen.querySelector('.player-timer');if(t)t.textContent=Math.ceil(d.remaining)+' с';}
       return;
     }
     lateJoinWaitRendered=false;
     if(d.team_play_mode==='relay'&&!d.can_answer){
       if(!relayWaitRendered||current!==d.question.id){
         current=d.question.id;relayWaitRendered=true;showOnly(questionScreen);
         questionContent.innerHTML=`<div class="live-wait live-wait-full"><div class="live-q-count">КОМАНДНА ЕСТАФЕТА</div><h2>Зараз відповідає ${esc(d.active_nickname||'ваш товариш по команді')}</h2><p>Ваша черга на наступному питанні.</p><div class="player-timer">${Math.ceil(d.remaining)} с</div></div>`;
       }else{const t=questionScreen.querySelector('.player-timer');if(t)t.textContent=Math.ceil(d.remaining)+' с';}
       return;
     }
     relayWaitRendered=false;
     if(current!==d.question.id){
       current=d.question.id;answered=!!d.answered;lastBoardSignature=d.question.board_mode?boardSignature(d.question):'';renderQuestion(d.question,d.remaining);
       if(answered){
         questionScreen.querySelectorAll('.live-visual-answer,.live-answer-choice,.live-letter-tile,.live-match-answer,.live-pair-item,.live-letters-submit,.live-match-submit,.live-pairs-submit,.live-text-submit').forEach(b=>b.disabled=true);
         if(d.my_response&&lastResponseQuestion!==current){
           lastResponseQuestion=current;
           handlePlayerAnswerResponse(!!Number(d.my_response.is_correct),Number(d.my_response.points||0),d.rank,d.score,d.ranking||[],Number(d.my_response.correct_count||0),Number(d.my_response.wrong_count||0));
         }
       }
     }else{
       const t=questionScreen.querySelector('.player-timer');if(t)t.textContent=Math.ceil(d.remaining)+' с';
       const elapsedNode=questionScreen.querySelector('[data-find-pairs-elapsed]');
       if(elapsedNode)elapsedNode.textContent=(()=>{const elapsed=Math.max(0,Math.floor(Number(d.question?.time_limit||0)-Number(d.remaining||0)));return String(Math.floor(elapsed/60)).padStart(2,'0')+':'+String(elapsed%60).padStart(2,'0');})();
       if(d.question.board_mode&&!flowLock){const signature=boardSignature(d.question);if(signature!==lastBoardSignature){lastBoardSignature=signature;renderQuestion(d.question,d.remaining);}}
       if(d.answered){
         answered=true;
         questionScreen.querySelectorAll('.live-visual-answer,.live-answer-choice,.live-letter-tile,.live-match-answer,.live-pair-item,.live-letters-submit,.live-match-submit,.live-pairs-submit,.live-text-submit').forEach(b=>b.disabled=true);
         if(d.my_response&&lastResponseQuestion!==current){
           lastResponseQuestion=current;
           handlePlayerAnswerResponse(!!Number(d.my_response.is_correct),Number(d.my_response.points||0),d.rank,d.score,d.ranking||[],Number(d.my_response.correct_count||0),Number(d.my_response.wrong_count||0));
         }
       }
     }
   }catch(e){
     successful=false;
     const offline=(typeof navigator!=='undefined'&&!navigator.onLine);
     markConnectionError(offline?'Немає підключення до інтернету. Спробуємо відновити гру автоматично…':'Зв’язок із грою тимчасово перервано. Відновлюємо участь…');
     playerPollDelay=Math.min(12000,Math.max(1800,Math.round(playerPollDelay*1.8)));
   }finally{
     playerPollBusy=false;
     if(!finished){
       const delay=document.visibilityState==='hidden'?Math.max(4000,playerPollDelay):playerPollDelay;
       schedulePlayerPoll(successful?delay:Math.max(delay,playerPollDelay));
     }
   }
 }
 document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible'){playerPollDelay=1200;schedulePlayerPoll(80);}});
 window.addEventListener('online',()=>{playerPollDelay=1200;schedulePlayerPoll(80);});
 window.addEventListener('offline',()=>markConnectionError('Немає підключення до інтернету. Гра збереже ваш прогрес і підключиться повторно.'));
 window.addEventListener('pagehide',()=>window.clearTimeout(playerPollTimer),{once:true});
 async function answer(a){
   if(answered||flowLock||finished)return;
   answered=true;flowLock=true;
   const controls=questionScreen.querySelectorAll('.live-visual-answer,.live-answer-choice,.live-letter-tile,.live-match-answer,.live-pair-item,.live-letters-submit,.live-match-submit,.live-pairs-submit,.live-text-submit');
   controls.forEach(button=>button.disabled=true);
   const fd=new FormData();fd.append('csrf',liveCsrf);
   if(a&&typeof a==='object'&&typeof a.text==='string')fd.append('answer',a.text);else fd.append('answer_id',String(a));
   try{
     const controller=new AbortController();const timeout=window.setTimeout(()=>controller.abort(),15000);
     let response;try{response=await fetch(api,{method:'POST',body:fd,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},signal:controller.signal});}finally{window.clearTimeout(timeout);}
     const data=await response.json().catch(()=>({}));
     if(data.csrf)liveCsrf=String(data.csrf);
     if(data.ok){lastResponseQuestion=current;handlePlayerAnswerResponse(!!data.correct,Number(data.points||0),Number(data.rank||1),Number(data.score||0),data.ranking||[],Number(data.correct_count||0),Number(data.wrong_count||0));return;}
     if(data.relay_wait){
       answered=false;flowLock=false;
       showOnly(questionScreen);
       questionContent.innerHTML=`<div class="live-wait live-wait-full">Зараз відповідає ${esc(data.active_nickname||'товариш по команді')}. Чекайте своєї черги.</div>`;
       return;
     }
     if(data.expired){
       answered=true;flowLock=false;
       controls.forEach(button=>button.disabled=true);
       showAnswerError(data.error||'Час на відповідь завершився. Очікуйте наступного питання.');
       const timer=questionScreen.querySelector('.live-timer-pill');if(timer)timer.textContent='Час вичерпано';
       return;
     }
     answered=false;flowLock=false;
     controls.forEach(button=>button.disabled=false);
     showAnswerError(data.error||(!Object.keys(data).length?'Сервер повернув порожню або некоректну відповідь. Оновіть сторінку та спробуйте ще раз.':`Не вдалося надіслати відповідь (HTTP ${response.status}). Спробуйте ще раз.`));
   }catch(error){
     answered=false;flowLock=false;
     controls.forEach(button=>button.disabled=false);
     showAnswerError(error?.message||'Помилка мережі. Перевірте підключення та надішліть відповідь ще раз.');
   }
 }
 poll();
})();</script>
