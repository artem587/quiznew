<?php
$pairsSettings = qs_interaction_settings_for_row($set ?? [], 'pairs');
$deck=[];
foreach(($cards??[]) as $card){
    $deck[]=$card;
    $deck[]=$card;
}
if (!empty($pairsSettings['shuffle_on_start'])) {
    shuffle($deck);
}
$totalPairs=count($cards??[]);
?>
<div class="section-title">
  <div><span class="eyebrow">ПОШУК ОДНАКОВИХ ПАР</span><h1><?=e($set['title'])?></h1><p class="muted">Відкрийте дві картки. Якщо їхній вміст однаковий, обидві картки зникнуть із поля.</p></div>
  <?php if(in_array((string)($me['role']??''),['teacher','admin'],true)): ?><form method="post" action="<?=url('live-from-memory/'.$set['id'])?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button type="submit" class="btn primary">⚡ Запустити цю гру в Live</button></form><?php endif; ?>
</div>
<div class="pairs-status-bar card">
  <div><span>Знайдено пар</span><strong id="pairsFound">0 / <?=$totalPairs?></strong></div>
  <div><span>Ходи</span><strong id="pairsMoves">0</strong></div>
  <div><span>Час</span><strong id="pairsTime">00:00</strong></div>
</div>
<div class="pairs-board" id="pairsBoard" data-total-pairs="<?=$totalPairs?>">
<?php foreach($deck as $index=>$card): $pairKey=(string)(int)$card['id']; ?>
  <button type="button" class="pair-tile" data-card-id="<?=e($card['id'])?>" data-pair-id="<?=e($pairKey)?>" aria-label="Закрита картка">
    <span class="pair-tile-inner">
      <span class="pair-tile-back">?</span>
      <span class="pair-tile-face">
        <?php if(!empty($card['image_path'])): ?><img src="<?=e(asset_url($card['image_path']))?>" alt=""><?php endif; ?>
        <?php if(trim((string)($card['text_content']??''))!==''): ?><b><?=e($card['text_content'])?></b><?php endif; ?>
      </span>
    </span>
  </button>
<?php endforeach; ?>
</div>
<div class="pairs-complete card" id="pairsComplete" hidden>
  <div class="pairs-complete-icon">🎉</div><h2>Усі пари знайдено!</h2><p class="muted">Чудова робота! Ви знайшли всі однакові картки.</p>
  <button type="button" class="btn primary" id="finishPairs">Зберегти результат</button>
</div>
<div class="qs-inline-actions" style="margin-top:18px"><a class="btn ghost" href="<?=url('course/'.$set['course_id'])?>">← Повернутися до курсу</a></div>
<script>
(()=>{
  const board=document.getElementById('pairsBoard'),tiles=[...board.querySelectorAll('.pair-tile')];
  const total=Number(board.dataset.totalPairs||0),foundEl=document.getElementById('pairsFound'),movesEl=document.getElementById('pairsMoves'),timeEl=document.getElementById('pairsTime');
  const done=document.getElementById('pairsComplete'),finish=document.getElementById('finishPairs');
  let first=null,locked=false,found=0,moves=0,seconds=0,started=false;
  const matchedCardIds=new Set();
  const clock=setInterval(()=>{if(!started||found>=total)return;seconds++;timeEl.textContent=String(Math.floor(seconds/60)).padStart(2,'0')+':'+String(seconds%60).padStart(2,'0');},1000);
  function reveal(tile){tile.classList.add('is-open');tile.setAttribute('aria-label','Відкрита картка');}
  function conceal(tile){tile.classList.remove('is-open','is-mismatch');tile.setAttribute('aria-label','Закрита картка');}
  function match(a,b){
    a.classList.add('is-matched');b.classList.add('is-matched');a.disabled=true;b.disabled=true;
    const matchedId=String(a.dataset.cardId||b.dataset.cardId||'');
    if(matchedId)matchedCardIds.add(matchedId);
    // Remove the matched tiles after the short fade so the grid closes the gaps.
    setTimeout(()=>{a.remove();b.remove();},230);
    found++;foundEl.textContent=found+' / '+total;
  }
  tiles.forEach(tile=>tile.addEventListener('click',()=>{
    if(locked||tile.disabled||tile.classList.contains('is-open')||tile.classList.contains('is-matched'))return;
    started=true;reveal(tile);
    if(!first){first=tile;return;}
    const second=tile;first=null;moves++;movesEl.textContent=String(moves);
    const other=tiles.find(t=>t!==second&&t.classList.contains('is-open')&&!t.classList.contains('is-matched'));
    if(other&&second.dataset.pairId===other.dataset.pairId){
      match(other,second);
      if(found===total){clearInterval(clock);done.hidden=false;done.scrollIntoView({behavior:'smooth',block:'center'});}
    }else{
      locked=true;if(second)second.classList.add('is-mismatch');if(other)other.classList.add('is-mismatch');
      setTimeout(()=>{if(other)conceal(other);conceal(second);locked=false;},850);
    }
  }));
  finish.addEventListener('click',()=>{
    if(finish.disabled)return;
    finish.disabled=true;finish.textContent='Сохраняем результат…';
    const payload=<?=json_encode(array_map(static fn($c)=>['id'=>(int)$c['id']],$cards??[]),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>.map(item=>({...item,answer:matchedCardIds.has(String(item.id))?'1':'0'}));
    const form=document.createElement('form');form.method='post';form.action='<?=url('attempt-save/'.$set['id'])?>';
    const csrf=document.createElement('input');csrf.type='hidden';csrf.name='csrf';csrf.value='<?=e(csrf())?>';form.appendChild(csrf);
    const mode=document.createElement('input');mode.type='hidden';mode.name='mode';mode.value='pairs';form.appendChild(mode);
    const answers=document.createElement('input');answers.type='hidden';answers.name='answers';answers.value=JSON.stringify(payload);form.appendChild(answers);
    document.body.appendChild(form);form.submit();
  });
  if(total<1){board.innerHTML='<div class="card empty">В этом наборе пока нет карточек.</div>';}
})();
</script>
