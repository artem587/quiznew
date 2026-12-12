<?php
$cardTotal = count($cards ?? []);
?>
<div class="page-head flash-study-head">
  <div>
    <span class="eyebrow">ОТДЕЛЬНЫЙ РЕЖИМ · НАВЧАЛЬНІ КАРТКИ</span>
    <h1><?=e($quiz['title'])?></h1>
    <p class="muted">На лицьовій стороні — запитання або слово. Натисніть картку, щоб перевернути її та побачити відповідь. Натисніть ще раз, щоб повернути назад.</p>
  </div>
</div>
<?php if($cardTotal > 0): ?>
<section class="card flash-study-progress" aria-live="polite">
  <div class="flash-study-progress-top"><strong>Переглянуто карток</strong><span id="flashViewedCount">0 з <?=$cardTotal?></span></div>
  <div class="flash-study-progress-track"><span id="flashViewedBar" style="width:0%"></span></div>
  <p class="muted">Цей режим призначений для повторення матеріалу. Він рахує переглянуті картки, а не правильні чи неправильні відповіді.</p>
</section>
<div class="flash3d-grid flash-study-grid" id="flashcardQuizGrid">
<?php foreach($cards as $i=>$c): ?>
  <div class="flash3d-card flash-study-card" data-card-id="<?=e($c['id'])?>" data-viewed="0" tabindex="0" role="button" aria-pressed="false" aria-label="Картка <?=($i+1)?>. Натисніть, щоб перевернути">
    <div class="flash3d-inner">
      <span class="flash3d-face flash3d-front">
        <span class="flash3d-number">#<?=($i+1)?> · ЗАПИТАННЯ</span>
        <?php if(trim((string)($c['front_text']??''))!==''): ?><span class="flash3d-text"><?=e($c['front_text'])?></span><?php endif; ?>
        <?php if(!empty($c['front_image_path'])): ?><img src="<?=e(asset_url($c['front_image_path']))?>" alt="" class="card-image"><?php endif; ?>
        <?php if(trim((string)($c['front_text']??''))==='' && empty($c['front_image_path'])): ?><span class="flash3d-text muted">Лицьова сторона</span><?php endif; ?>
        <?php if(!empty($c['front_audio_path']) || trim((string)($c['front_text']??''))!==''): ?><button type="button" class="audio-one" data-src="<?=e(asset_url($c['front_audio_path']??''))?>" data-text="<?=e($c['front_text']??'')?>" aria-label="Прослухати лицьову сторону">🔊</button><?php endif; ?>
        <span class="flash-study-hint">Натисніть, щоб побачити відповідь ↻</span>
      </span>
      <span class="flash3d-face flash3d-back">
        <span class="flash3d-number">#<?=($i+1)?> · ВІДПОВІДЬ</span>
        <?php if(trim((string)($c['back_text']??''))!==''): ?><span class="flash3d-text"><?=e($c['back_text'])?></span><?php endif; ?>
        <?php if(!empty($c['back_image_path'])): ?><img src="<?=e(asset_url($c['back_image_path']))?>" alt="" class="card-image"><?php endif; ?>
        <?php if(trim((string)($c['back_text']??''))==='' && empty($c['back_image_path'])): ?><span class="flash3d-text muted">Зворотна сторона</span><?php endif; ?>
        <?php if(!empty($c['back_audio_path']) || trim((string)($c['back_text']??''))!==''): ?><button type="button" class="audio-one" data-src="<?=e(asset_url($c['back_audio_path']??''))?>" data-text="<?=e($c['back_text']??'')?>" aria-label="Прослухати зворотну сторону">🔊</button><?php endif; ?>
        <span class="flash-study-hint">Натисніть, щоб повернути картку ↺</span>
      </span>
    </div>
  </div>
<?php endforeach; ?>
</div>
<div class="qs-inline-actions flash-study-actions">
  <?php if(($me['role']??'')==='student'): ?>
    <button type="button" class="btn primary" id="finishFlashcards">Завершити вивчення</button>
  <?php else: ?>
    <span class="muted">Попередній перегляд викладача: спроба не записується.</span>
  <?php endif; ?>
  <a class="btn ghost" href="<?=url('course/'.$quiz['course_id'])?>">← Повернутися до курсу</a>
</div>
<?php else: ?>
<div class="card empty">У цьому квізі ще немає карток. Попросіть викладача додати їх.</div>
<a class="btn ghost" href="<?=url('course/'.$quiz['course_id'])?>">← Повернутися до курсу</a>
<?php endif; ?>
<style>
.flash-study-progress{margin:16px 0 20px;padding:18px 20px}.flash-study-progress-top{display:flex;justify-content:space-between;gap:12px;margin-bottom:10px}.flash-study-progress-track{height:9px;border-radius:5px;background:var(--line);overflow:hidden}.flash-study-progress-track span{display:block;height:100%;border-radius:5px;background:var(--accent);transition:width .2s ease}.flash-study-progress p{margin:10px 0 0;font-size:13px}.flash-study-card{display:block;width:100%;padding:0;border:0;background:transparent;color:inherit;text-align:inherit;appearance:none}.flash-study-card .flash3d-face{color:var(--text)}.flash-study-card .flash-study-hint{display:block;margin-top:auto;color:var(--muted);font-size:12px;font-weight:650}.flash-study-card .flash3d-back{background:var(--surface-2,var(--surface))}.flash-study-card .flash3d-inner{display:block}.flash-study-card .flash3d-face{gap:13px}.flash-study-card .audio-one{z-index:5}.flash-study-actions{margin-top:20px}.flash-study-head{margin-bottom:12px}.flash-study-card:focus-visible{outline:3px solid var(--accent);outline-offset:4px;border-radius:5px;}</style>
<script>
(()=>{
 const cards=[...document.querySelectorAll('.flash-study-card')];
 const count=document.getElementById('flashViewedCount');
 const bar=document.getElementById('flashViewedBar');
 const total=cards.length;
 function updateProgress(){
   const viewed=cards.filter(c=>c.dataset.viewed==='1').length;
   if(count)count.textContent=viewed+' з '+total;
   if(bar)bar.style.width=(total?Math.round(viewed/total*100):0)+'%';
 }
 function flip(card){
   const flipped=!card.classList.contains('is-flipped');
   card.classList.toggle('is-flipped',flipped);
   card.setAttribute('aria-pressed',flipped?'true':'false');
   if(flipped && card.dataset.viewed!=='1')card.dataset.viewed='1';
   updateProgress();
 }
 cards.forEach(card=>{
   card.addEventListener('click',event=>{if(event.target.closest('.audio-one'))return;flip(card)});
   card.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){if(event.target.closest('.audio-one'))return;event.preventDefault();flip(card)}});
 });
 function speakText(text){
   if(!text)return;
   const lang=/[ієїґІЄЇҐ]/.test(text)?'uk-UA':/[а-яёА-ЯЁ]/.test(text)?'ru-RU':'en-US';
   if(window.qsSpeak){window.qsSpeak(text,lang);return;}
   if(window.speechSynthesis){window.speechSynthesis.cancel();const utterance=new SpeechSynthesisUtterance(text);utterance.lang=lang;window.speechSynthesis.speak(utterance);}
 }
 document.addEventListener('click',event=>{
   const button=event.target.closest('.flash-study-card .audio-one');if(!button)return;
   event.stopPropagation();const src=(button.dataset.src||'').trim(),text=(button.dataset.text||'').trim();
   if(src){const audio=new Audio(src);audio.play().catch(()=>speakText(text));}else speakText(text);
 });
 document.getElementById('finishFlashcards')?.addEventListener('click',()=>{
   const viewed=cards.filter(c=>c.dataset.viewed==='1').length;
   if(!viewed){alert('Спочатку відкрийте хоча б одну картку.');return;}
   if(viewed<total && !confirm('Переглянуто '+viewed+' із '+total+' карток. Завершити вивчення?'))return;
   const payload=cards.map(c=>({id:Number(c.dataset.cardId),answer:c.dataset.viewed==='1'?'1':'0'}));
   const form=document.createElement('form');form.method='post';form.action='<?=url('attempt-save/'.$quiz['id'])?>';
   form.innerHTML='<input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="mode" value="flashcards"><input type="hidden" name="answers">';
   form.elements.answers.value=JSON.stringify(payload);document.body.appendChild(form);form.submit();
 });
 updateProgress();
})();
</script>
