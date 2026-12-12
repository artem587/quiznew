<div class="live-host" data-game="<?=e($game['game_code'])?>" data-id="<?=$game['id']?>">
<div class="live-host-top"><div><span class="eyebrow">LIVE GAME</span><h1><?=e($game['title'])?></h1><div class="live-pin">PIN <b><?=e($game['game_code'])?></b></div><p class="muted">Дайте учасникам QR-код або PIN. Адреса входу: <b><?=e(base_url().'/index.php?url=live-join/'.$game['game_code'])?></b></p></div>
<div class="live-qr"><img alt="QR-код для входу" width="220" height="220" decoding="async" fetchpriority="low" data-qr-src="https://quickchart.io/qr?size=260&margin=2&text=<?=rawurlencode(base_url().'/index.php?url=live-join/'.$game['game_code'])?>"><small>Скануйте камерою телефону</small></div></div>
<section class="live-participant-roster card" id="host-participant-roster" aria-live="polite">
  <div class="live-participant-roster__head"><div><span class="eyebrow">УЧАСНИКИ LIVE</span><h2>Хто вже підключився</h2></div><strong id="host-participant-count"><?=count($initial_players??[])?></strong></div>
  <div class="live-participant-roster__list" id="host-participant-list">
    <?php if(empty($initial_players)): ?><p class="muted">Очікуємо підключення учасників… Відкрийте посилання або відскануйте QR-код.</p>
    <?php else: foreach($initial_players as $initialPlayer): ?>
      <div class="live-participant-chip"><span class="live-participant-chip__avatar"><?=e($initialPlayer['avatar']??'👤')?></span><span class="live-participant-chip__name"><?=e($initialPlayer['nickname']??'Учасник')?></span><?php if(!empty($initialPlayer['team_name'])): ?><span class="live-participant-chip__team"><?=e($initialPlayer['team_name'])?></span><?php endif; ?></div>
    <?php endforeach; endif; ?>
  </div>
</section>
<section class="live-late-joins" id="host-late-joins" hidden aria-live="polite"><div class="live-late-joins__head"><strong>👋 Приєдналися під час гри</strong><span id="host-late-joins-count">0</span></div><div class="live-late-joins__list" id="host-late-join-list"></div><p id="host-late-join-notice" class="live-late-joins__notice" hidden></p></section>
<div class="live-host-actions"><span id="host-status" class="muted live-host-status" role="status">Очікуємо початку гри</span><div class="live-host-controls"><button class="btn primary" id="host-start">▶ Почати гру</button><button class="btn ghost" id="host-next">Далі →</button><button class="btn danger" id="host-finish">Завершити</button></div></div>
<div class="live-host-grid live-host-grid--stacked"><section class="card live-stage"><div id="host-question"><div class="live-wait">Очікуємо учасників…</div></div></section><section class="card live-host-results-panel"><h2>Відповіді учасників</h2><div id="host-team-results" class="live-team-scoreboard"></div><div id="host-results" class="table-wrap"><p class="muted">Відповіді з’являться після початку гри.</p></div></section></div>

</div>
<script>
(()=>{
 const root=document.querySelector('.live-host'),id=root.dataset.id,api='<?=url('live-host-api')?>/'+id,q=document.getElementById('host-question'),status=document.getElementById('host-status');
 let hostCsrf='<?=csrf()?>';
 let last=-99,lastIntermission=-1,advancing=false,finishedRendered=false,pollBusy=false,renderRevision=0,lastRosterSignature='',lastTeamSignature='',lastResultsSignature='',hostPollDelay=1400,hostPollTimer=0;const seenPlayerIds=new Set();let firstPlayerPoll=true;
 const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
 const escAttr=s=>esc(s).replace(/`/g,'&#096;');
 const shapeNames=['circle','square','triangle','diamond','hexagon','star'],shapeGlyphs=['●','■','▲','◆','⬡','★'],palette=['red','blue','green','purple','orange','teal'];
 function visual(a,questionId,index=0){const shapeIndex=(Number(index)+Number(questionId||0))%shapeNames.length;return {shape:shapeNames[shapeIndex],glyph:shapeGlyphs[shapeIndex],color:palette[Number(index)%palette.length]};}
 async function call(action,extra={}){const fd=new FormData();fd.append('csrf',hostCsrf);fd.append('action',action);Object.entries(extra).forEach(([k,v])=>fd.append(k,String(v)));const r=await fetch(api,{method:'POST',body:fd,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});const d=await r.json();if(d.csrf)hostCsrf=String(d.csrf);if(!r.ok||d.action_error)throw new Error(d.action_error||d.error||'Дію не виконано');return d;}
 const imageUrl=(src)=>src && /^https?:\/\//i.test(String(src)) ? String(src) : '<?=e(base_url())?>/' + String(src || '').replace(/^\/+/, '');
 async function render(d){
   const results=document.getElementById('host-results');const players=d.players||[];const responses=d.responses||[];
   const teamResults=document.getElementById('host-team-results');
   const roster=document.getElementById('host-participant-list'),rosterCount=document.getElementById('host-participant-count');
   const rosterSignature=JSON.stringify([players.map(p=>[p.id,p.nickname,p.avatar,p.team_id,p.joined_at]),(d.teams||[]).map(t=>[t.id,t.name])]);
   if(rosterCount)rosterCount.textContent=String(players.length);
   if(roster&&rosterSignature!==lastRosterSignature){
     lastRosterSignature=rosterSignature;
     if(!players.length)roster.innerHTML='<p class="muted">Очікуємо підключення учасників… Відкрийте посилання або відскануйте QR-код.</p>';
     else roster.innerHTML=players.map(p=>{const team=(d.teams||[]).find(t=>Number(t.id)===Number(p.team_id));return '<div class="live-participant-chip"><span class="live-participant-chip__avatar">'+esc(p.avatar||'👤')+'</span><span class="live-participant-chip__name">'+esc(p.nickname||'Учасник')+'</span>'+(team?'<span class="live-participant-chip__team">'+esc(team.name)+'</span>':'')+'</div>';}).join('');
   }
   const latePanel=document.getElementById('host-late-joins'),lateList=document.getElementById('host-late-join-list'),lateCount=document.getElementById('host-late-joins-count'),lateNotice=document.getElementById('host-late-join-notice');
   const latePlayers=players.filter(p=>p.join_after_question!==null&&p.join_after_question!==undefined).sort((a,b)=>String(b.joined_at||'').localeCompare(String(a.joined_at||'')));
   if(latePanel){latePanel.hidden=latePlayers.length===0;if(lateCount)lateCount.textContent=String(latePlayers.length);if(lateList){lateList.innerHTML=latePlayers.map(p=>{const team=(d.teams||[]).find(t=>Number(t.id)===Number(p.team_id));const joined=String(p.joined_at||'').replace('T',' ').slice(0,16);return '<div class="live-late-join-chip"><span class="live-late-join-avatar">'+esc(p.avatar||'👤')+'</span><span class="live-late-join-copy"><b>'+esc(p.nickname)+'</b><small>'+esc(team?team.name:'Індивідуальна гра')+' · '+esc(joined)+'</small></span><strong>Новий</strong></div>';}).join('');}}
   const currentIds=players.map(p=>Number(p.id));
   if(!firstPlayerPoll){const arrivals=players.filter(p=>!seenPlayerIds.has(Number(p.id)));if(arrivals.length&&lateNotice){lateNotice.hidden=false;lateNotice.textContent='Щойно приєднався: '+arrivals.map(p=>p.nickname).join(', ');}}
   currentIds.forEach(pid=>seenPlayerIds.add(pid));firstPlayerPoll=false;
   const teamSignature=JSON.stringify([d.team_mode,d.status,d.total,d.teams||[],players.map(p=>[p.id,p.nickname,p.avatar,p.score,p.team_id]),responses.map(r=>[r.player_id,r.question_id,r.is_correct,r.points,r.given_answer,r.correct_answer])]);
   if(teamResults&&teamSignature!==lastTeamSignature&&!teamResults.contains(document.activeElement)){
     lastTeamSignature=teamSignature;
     if(d.team_mode==='teams'){const teamRows=d.teams||[];teamResults.innerHTML='<div class="live-team-score-grid">'+teamRows.map((t,i)=>{const members=players.filter(p=>Number(p.team_id)===Number(t.id));const memberIds=new Set(members.map(m=>Number(m.id)));const done=responses.filter(r=>memberIds.has(Number(r.player_id))).length;const possible=Math.max(1,members.length*Number(d.total||0));const progress=Math.max(0,Math.min(100,Math.round(done/possible*100)));return '<div class="live-team-score-card" style="--team-color:'+esc(t.color)+'"><div class="live-team-score-head"><b>'+esc(t.name)+'</b><strong>'+esc(t.score)+' б.</strong></div>'+(d.status==='lobby'?'<div class="live-team-edit-row"><input type="text" maxlength="60" value="'+esc(t.name)+'" data-team-name="'+Number(t.id)+'" aria-label="Назва команди"><input type="color" value="'+esc(t.color)+'" data-team-color="'+Number(t.id)+'" aria-label="Колір команди"></div>':'')+'<small>'+Number(t.member_count||0)+' учасників</small><div class="live-team-progress" role="img" aria-label="Виконано '+progress+' відсотків"><span style="width:'+progress+'%"></span></div><div class="live-team-members">'+members.map(m=>esc((m.avatar||'')+' '+m.nickname)).join(' · ')+'</div></div>';}).join('')+'</div>';}else teamResults.innerHTML='';
   }
   const resultsSignature=JSON.stringify([d.status,d.team_mode,d.team_distribution,players,responses]);
   if(results&&resultsSignature!==lastResultsSignature&&!results.contains(document.activeElement)){
     lastResultsSignature=resultsSignature;
     if(!players.length){results.innerHTML='<p class="muted">Учасники ще не приєдналися.</p>';}else{results.innerHTML='<table><thead><tr><th>Учень</th>'+(d.team_mode==='teams'?'<th>Команда</th>':'')+'<th>Бали</th><th>Відповіді</th></tr></thead><tbody>'+players.map(p=>{const rr=responses.filter(r=>Number(r.player_id)===Number(p.id));const teamCell=d.team_mode==='teams'?'<td><select data-assign-player="'+Number(p.id)+'" '+(d.status!=='lobby'||d.team_distribution!=='manual'?'disabled':'')+'><option value="0">Не призначено</option>'+(d.teams||[]).map(t=>'<option value="'+Number(t.id)+'" '+(Number(t.id)===Number(p.team_id)?'selected':'')+'>'+esc(t.name)+'</option>').join('')+'</select></td>':'';return '<tr><td>'+esc((p.avatar||'👤')+' '+p.nickname)+'</td>'+teamCell+'<td>'+esc(p.score)+'</td><td>'+(rr.length?rr.map(r=>'<div><b>'+esc(r.prompt)+'</b><br>'+((Number(r.is_correct)===1)?'✅ ':'❌ ')+'Вірно: '+Number(r.correct_count??(Number(r.is_correct)===1?1:0))+' · Помилок: '+Number(r.wrong_count??(Number(r.is_correct)===1?0:1))+' · Час: '+Number(r.elapsed_seconds||0)+' с · '+Number(r.points||0)+' балів<br>Відповідь: '+esc(r.given_answer||'—')+' · Правильно: '+esc(r.correct_answer||'—')+'</div>').join('<hr>'):'<span class="muted">Ще не відповідав</span>')+'</td></tr>';}).join('')+'</tbody></table>';}
   }
   if(d.status==='finished'){
     // One-time reveal animation: 3rd place -> 2nd place -> 1st place. Polling never rebuilds it.
     if(!finishedRendered){
       finishedRendered=true;
       const isTeamGame=d.team_mode==='teams';
       const top=(isTeamGame?(d.teams||[]):players).slice(0,3);
       const labelFor=place=>place===3?'3 МЕСТО':place===2?'2 МЕСТО':'1 МЕСТО';
       const playerFor=place=>place===1?top[0]:place===2?top[1]:top[2];
       const displayName=pl=>isTeamGame?(pl?.name||'—'):`${pl?.avatar||''} ${pl?.nickname||''}`;
       const revealPlace=(place)=>{
         const pl=playerFor(place);
         q.innerHTML=`<section class="live-place-reveal place-reveal-${place}" aria-live="polite"><div class="live-place-reveal-kicker">🏆 РЕЗУЛЬТАТЫ ИГРЫ</div><div class="live-place-reveal-medal">${place===1?'🥇':place===2?'🥈':'🥉'}</div><h1>${labelFor(place)}</h1><div class="live-place-reveal-name">${esc(displayName(pl))}</div><div class="live-place-reveal-score">${pl?`${esc(pl.score)} баллов`:''}</div></section>`;
       };
       const showPodium=()=>{
         q.innerHTML='<section id="host-podium" class="card live-host-podium"><div class="live-podium-cup">🏆</div><h1>Пьедестал победителей</h1><p class="muted">3 место → 2 место → 1 место</p><div class="podium-wrapper"><div class="podium-step step-2"><div class="podium-player" id="host-podium-user-2">—</div><div class="podium-pillar">2</div></div><div class="podium-step step-1"><div>👑</div><div class="podium-player" id="host-podium-user-1">—</div><div class="podium-pillar">1</div></div><div class="podium-step step-3"><div class="podium-player" id="host-podium-user-3">—</div><div class="podium-pillar">3</div></div></div></section>';
         [2,1,3].forEach(place=>{const el=document.getElementById('host-podium-user-'+place),pl=playerFor(place);if(el)el.textContent=pl?`${displayName(pl)} · ${pl.score} б.`:'—';});
       };
       revealPlace(3);
       setTimeout(()=>{revealPlace(2);setTimeout(()=>{revealPlace(1);setTimeout(showPodium,1450);},1450);},1450);
     }
     status.textContent='Гру завершено';return;
   }
   finishedRendered=false;
   if(d.phase==='intermission'){
     const questionId=Number(d.question?.id||0);
     if(lastIntermission!==questionId){
       lastIntermission=questionId;last=-99;
       const responsesForQuestion=responses.filter(r=>Number(r.question_id)===questionId);
       q.innerHTML=`<section class="live-intermission-board"><div class="live-intermission-kicker">ПІСЛЯ ПИТАННЯ ${esc(d.question?.number||'')}</div><h2>Проміжний рейтинг</h2><p class="muted">Бали за відповідь уже враховані в рахунку.</p><div class="live-intermission-timer" data-intermission-timer></div><ol>${players.map((p,i)=>{const answer=responsesForQuestion.find(r=>Number(r.player_id)===Number(p.id));const points=Number(answer?.points||0);return `<li class="live-rank-entry"><span class="live-rank-place">${i+1}</span><span class="live-rank-name">${esc(p.avatar+' '+p.nickname)}</span><span class="live-rank-score">${esc(p.score)} б.</span>${points?`<span class="live-round-points">+${points}</span>`:''}</li>`}).join('')||'<li class="muted">Учасників ще немає.</li>'}</ol></section>`;
     }
     const timer=q.querySelector('[data-intermission-timer]');
     if(timer)timer.textContent=`Наступне питання через ${Math.max(0,Number(d.intermission_remaining)||0)} с`;
     if(Number(d.intermission_remaining)<=0&&!advancing){
       advancing=true;
       try{await call('next');last=-99;lastIntermission=-1;}
       finally{advancing=false;}
     }
     status.textContent='Проміжний рейтинг';return;
   }
   lastIntermission=-1;
   if(d.question){
     if(last!==d.question.id){
       last=d.question.id;
       const boardIntro=`<div class="live-host-board-intro"><span class="live-host-board-icon">${d.question.board_mode==='matching'?'↔':'▦'}</span><div><b>${d.question.board_mode==='matching'?'Зіставлення':'Знайди пари'}</b><p class="muted">Ігрове поле класу · прогрес кожного учасника праворуч.</p></div></div>`;
       const pairsPreview=d.question.board_mode==='matching'?`<div class="matching-game live-host-pairs-preview"><section class="matching-column"><div class="matching-column-title">Питання</div>${(d.question.matching_left||[]).map(item=>`<div class="match-card"><span class="match-card-content">${item.image_url?`<img class="match-image" src="${escAttr(imageUrl(item.image_url))}" alt="">`:''}${esc(item.prompt||'')}</span></div>`).join('')}</section><section class="matching-column"><div class="matching-column-title">Відповіді</div>${(d.question.matching_right||[]).map(item=>`<div class="match-card"><span class="match-card-content">${item.image_url?`<img class="match-image" src="${escAttr(imageUrl(item.image_url))}" alt="">`:''}${esc(item.answer_text||'')}</span></div>`).join('')}</section></div>`:'';
       const pairsCards=d.question.board_mode==='find_pairs'?`<div class="pairs-board live-host-find-pairs-preview">${(d.question.find_pairs_cards||[]).map(()=>'<div class="pair-tile"><span class="pair-tile-inner"><span class="pair-tile-back">?</span></span></div>').join('')}</div>`:'';
       const boardPreview=d.question.board_mode==='closed_cards'?`<div class="memory-game-grid live-host-closed-cards-preview">${(d.question.closed_cards||[]).map((card,index)=>`<div class="memory-card-closed qs-memory-card" aria-label="Закрита картка номер ${Number(card.card_number)||index+1}"><span class="memory-card-back" aria-hidden="true"><span class="closed-card-pattern"></span><span class="closed-card-number">${Number(card.card_number)||index+1}</span></span><span class="memory-face"></span></div>`).join('')}</div>`:'';
       const isProgressBoard=['matching','find_pairs'].includes(d.question.board_mode);
       const answerPreview=isProgressBoard?`${boardIntro}${pairsPreview}${pairsCards}`:boardPreview||`<div class="live-answer-preview live-visual-grid">${(d.question.answers||[]).map((a,i)=>{const v=visual(a,d.question.id,i);return `<div class="live-visual-host-card live-color-${v.color} live-shape-${v.shape}"><span class="live-shape-glyph">${v.glyph}</span>${a.image_url?`<img class="live-answer-image" src="${escAttr(imageUrl(a.image_url))}" alt="">`:''}<b>${esc(a.answer_text)}</b></div>`}).join('')}</div>`;
       q.innerHTML=`<div class="live-question-heading"><div class="live-q-count">ПИТАННЯ ${d.question.number} / ${d.total}</div></div><h2 class="live-host-prompt">${esc(d.question.prompt)}</h2>${d.question.image_url?`<img class="live-question-image" src="${escAttr(imageUrl(d.question.image_url))}">`:''}${answerPreview}${d.question.board_mode?'<section id="host-board-progress" class="live-host-board-progress"></section>':''}<div class="live-timer" id="host-timer"></div>`;
     }
     const progressNode=document.getElementById('host-board-progress');
     if(progressNode){
       const boardProgress=d.board_progress||[];
       const totalPlayers=(d.players||[]).length;
       const completed=boardProgress.filter(p=>p.complete||p.answered).length;
       const renderTile=card=>{const revealed=!!card.matched;return `<div class="live-host-mini-tile ${card.matched?'is-matched':''}">${revealed?`<span class="live-host-mini-face">${card.image_url?`<img src="${escAttr(imageUrl(card.image_url))}" alt="" loading="lazy">`:''}${card.text?`<b>${esc(card.text)}</b>`:''}</span>`:'<span class="live-host-mini-back">?</span>'}</div>`;};
       const boardSignature=JSON.stringify([d.question?.id,boardProgress]);
       if(progressNode.dataset.signature!==boardSignature){progressNode.dataset.signature=boardSignature;progressNode.innerHTML=boardProgress.length?`<div class="live-host-board-progress-head"><h3>Поточний прогрес учасників</h3><strong>${completed} / ${totalPlayers} завершили</strong></div><div class="live-host-board-progress-grid">${boardProgress.map(p=>{
         const board=d.question.board_mode;
         const label=board==='find_pairs'?`Знайдено пар ${Number(p.found||0)} з ${Number(p.total||0)} · ходів ${Number(p.moves||0)}`:board==='matching'?`Обрано зв’язків ${Number(p.matched||0)} з ${Number(p.total||0)} · правильних ${Number(p.correct_pairs||0)}`:(Number(p.questions||0)>0?`Переглянуто ${Number(p.opened||0)} карток · відповідей ${Number(p.answered||0)} з ${Number(p.questions||0)}`:`Переглянуто ${Number(p.opened||0)} з усіх карток`);
         const stateLabel=board==='closed_cards'?(p.complete?'Переглянув усі картки':(Number(p.opened||0)>0?'Переглядає картки':'Ще не почав')):(p.complete||p.answered?'Відповів':(Number(p.matched??p.found??p.answered??0)>0?'Відповідає':'Ще не почав'));
         const elapsedLabel=`${Math.floor(Number(p.elapsed_seconds||0)/60)}:${String(Number(p.elapsed_seconds||0)%60).padStart(2,'0')}`;
         const findBoard=board==='find_pairs'?`<div class="live-host-game-view"><div class="live-host-game-view__head"><b>Поле учня</b><span>${Number(p.moves||0)} ходів · знайдено ${Number(p.found||0)} з ${Number(p.total||0)} пар · ${elapsedLabel}</span></div><div class="live-host-mini-board live-host-mini-board-pairs">${(p.cards||[]).map(renderTile).join('')}</div></div>`:'';
         const matchingBoard=board==='matching'?`<div class="live-host-game-view"><div class="live-host-game-view__head"><b>Відповіді учня</b><span>${Number(p.matched||0)} з ${Number(p.total||0)} пар · правильно ${Number(p.correct_pairs||0)} · ${elapsedLabel}</span></div><div class="live-host-matching-board">${(p.pairs||[]).map(pair=>`<div class="live-host-matching-row ${pair.selected?(pair.is_correct?'is-correct':'is-wrong'):''}"><span class="live-host-matching-item">${pair.left?.image_url?`<img src="${escAttr(imageUrl(pair.left.image_url))}" alt="">`:''}<b>${esc(pair.left?.text||'')}</b></span><span class="live-host-matching-arrow">${pair.selected?(pair.is_correct?'✓':'×'):'→'}</span><span class="live-host-matching-item ${pair.selected?(pair.is_correct?'is-correct':'is-wrong'):'is-pending'}">${pair.selected?.image_url?`<img src="${escAttr(imageUrl(pair.selected.image_url))}" alt="">`:''}<b>${esc(pair.selected?.text||'Очікує вибору')}</b></span></div>`).join('')}</div></div>`:'';
         const answers=(p.answers||[]).map(a=>`<div class="live-host-board-answer"><b>${a.is_correct?'Правильно':'Неправильно'}</b><span>Відповідь: ${esc(a.answer_text||'—')}</span><small>Правильна відповідь: ${esc(a.correct_answer||'—')}</small></div>`).join('');
         const answerDetails=answers?`<details class="live-host-board-answers"><summary>Переглянути відповіді (${(p.answers||[]).length})</summary>${answers}</details>`:'';
         const revealedCards=d.question.board_mode==='closed_cards'?(p.revealed_cards||[]).map(card=>{
           const task=card.task_payload||{};const content=card.content_type==='task'?(card.task_type==='fill'?task.sentence_template:card.task_type==='sentence'?task.sentence:task.correct_answer):(card.question_text||card.text_content||'Інформаційна картка');
           const kind=card.content_type==='task'?({fill:'Вставка слова',sentence:'Складання речення',letters:'Складання слова'}[card.task_type]||'Завдання'):card.content_type==='question'?'Питання':'Інформація';
           return `<div class="live-host-revealed-card"><b>Картка #${Number(card.card_number)||'—'} · ${kind}</b><span>${esc(content||'')}</span>${card.image_url?`<img src="${escAttr(imageUrl(card.image_url))}" alt="">`:''}</div>`;
         }).join(''):'';
         const revealedDetails=revealedCards?`<details class="live-host-board-answers"><summary>Відкритий вміст (${(p.revealed_cards||[]).length})</summary><div class="live-host-revealed-list">${revealedCards}</div></details>`:'';
         return `<article class="live-host-board-progress-card ${p.complete||p.answered?'is-complete':''}"><header><span class="live-host-board-player">${esc(p.avatar||'👤')} ${esc(p.nickname)}</span><span class="live-host-board-state">${esc(stateLabel)}</span></header><div class="live-host-board-metric">${esc(label)}</div><div class="live-host-board-meter"><span style="width:${Math.max(0,Math.min(100,Number(p.total||p.questions||1)?Number((p.matched??p.found??p.opened??0)/(p.total||p.questions||1))*100:0))}%"></span></div>${findBoard}${matchingBoard}${revealedDetails}${answers?answerDetails:''}<footer><span>${p.answered?'Проверено и отправлено':(Number(p.matched??p.found??p.opened??0)>0?'Ответ в процессе':'Ожидает начала')}</span><b>${Number(p.score||0)} балів</b></footer></article>`;
       }).join('')}</div>`:'<p class="muted">Учасники ще не почали взаємодіяти з ігровим полем.</p>';}
     }
     const rem=Number(d.question.remaining ?? d.question.time_limit),t=document.getElementById('host-timer');if(t)t.textContent=Math.ceil(rem)+' с';
     if(rem<=0&&!advancing){advancing=true;try{await call('next');last=-99;}finally{advancing=false;}}
   }else if(d.status==='lobby')q.innerHTML='<div class="live-wait live-wait-full">👥 Учасники приєднуються. Натисніть «Почати гру», коли готові.</div>';
   status.textContent=d.status==='running'?'Гра триває':'Лобі';
 }
 async function poll(){
   if(pollBusy||finishedRendered)return;
   pollBusy=true;let successful=false;
   try{
     const revision=renderRevision,controller=new AbortController();
     const timeout=window.setTimeout(()=>controller.abort(),12000);
     let r;try{r=await fetch(api,{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'},signal:controller.signal});}finally{window.clearTimeout(timeout);}
     if(!r.ok)throw new Error('HTTP '+r.status);
     const d=await r.json();if(d.csrf)hostCsrf=String(d.csrf);successful=true;hostPollDelay=1400;
     if(revision===renderRevision)await render(d);
   }catch(e){
     if(status)status.textContent=(typeof navigator!=='undefined'&&!navigator.onLine)?'Немає інтернету. Автоматично відновлюємо зв’язок…':'Зв’язок із грою тимчасово перервано. Повторне підключення…';
     hostPollDelay=Math.min(12000,Math.max(1800,Math.round(hostPollDelay*1.8)));
   }finally{
     pollBusy=false;
     if(!finishedRendered){window.clearTimeout(hostPollTimer);hostPollTimer=window.setTimeout(poll,successful?hostPollDelay:Math.max(hostPollDelay,4000));}
   }
 }
 window.addEventListener('online',()=>{hostPollDelay=1400;window.clearTimeout(hostPollTimer);hostPollTimer=window.setTimeout(poll,80);});
 window.addEventListener('offline',()=>{if(status)status.textContent='Немає інтернету. Дані гри залишаються на сервері.';});
 document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible'){hostPollDelay=1400;window.clearTimeout(hostPollTimer);hostPollTimer=window.setTimeout(poll,80);}});
 window.addEventListener('pagehide',()=>window.clearTimeout(hostPollTimer),{once:true});
 document.getElementById('host-results')?.addEventListener('change',async e=>{const select=e.target.closest('[data-assign-player]');if(!select)return;try{await call('assign_team',{player_id:select.dataset.assignPlayer,team_id:select.value});status.textContent='Учасника переведено до команди';}catch(err){status.textContent=err.message;}});
 document.getElementById('host-team-results')?.addEventListener('change',async e=>{const input=e.target.closest('[data-team-name],[data-team-color]');if(!input)return;const teamId=input.dataset.teamName||input.dataset.teamColor;const row=input.closest('.live-team-score-card');const name=row?.querySelector('[data-team-name]')?.value||'';const color=row?.querySelector('[data-team-color]')?.value||'';try{await call('update_team',{team_id:teamId,name,color});status.textContent='Назву та колір команди збережено';}catch(err){status.textContent=err.message;}});
 const startButton=document.getElementById('host-start'),nextButton=document.getElementById('host-next'),finishButton=document.getElementById('host-finish');
 startButton.onclick=async()=>{startButton.disabled=true;renderRevision++;status.textContent='Запускаємо гру…';try{const d=await call('start');last=-99;lastIntermission=-1;finishedRendered=false;lastResultsSignature='';lastTeamSignature='';await render(d);}catch(e){status.textContent=e.message;}finally{startButton.disabled=false;}};
 nextButton.onclick=async()=>{nextButton.disabled=true;renderRevision++;try{const d=await call('next');last=-99;lastIntermission=-1;await render(d);}catch(e){status.textContent=e.message;}finally{nextButton.disabled=false;}};
 finishButton.onclick=async()=>{finishButton.disabled=true;renderRevision++;try{const d=await call('finish');last=-99;await render(d);}catch(e){status.textContent=e.message;}finally{finishButton.disabled=false;}};
 const qr=document.querySelector('.live-qr img[data-qr-src]');if(qr){const loadQr=()=>{if(!qr.hasAttribute('src'))qr.src=qr.dataset.qrSrc;};if('requestIdleCallback'in window)window.requestIdleCallback(loadQr,{timeout:1200});else window.setTimeout(loadQr,450);}
 poll();
})();
</script>
