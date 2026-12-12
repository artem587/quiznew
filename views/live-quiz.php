<div class="page-head live-head"><div><a class="back" href="<?=url('course/'.$quiz['course_id'])?>">← Курс</a><span class="eyebrow">LIVE QUIZ</span><h1>🎮 <?=e($quiz['title'])?></h1><p class="muted">Збережений квіз. PIN і QR-код створюються окремо для кожного запуску.</p></div></div>

<div class="live-manager-toolbar card">
<div class="actions">
<a class="btn ghost" href="<?=url('live-edit/'.$quiz['id'])?>">✏️ Редагувати</a>
<form method="post" action="<?=url('live-delete/'.$quiz['id'])?>" class="inline-form" onsubmit="return confirm('Видалити цей Live-квіз і всі його сесії?')">
<input type="hidden" name="csrf" value="<?=csrf()?>"><button class="btn danger">🗑 Видалити</button>
</form>
</div>
<span class="muted">Збережено <?=e($quiz['created_at'])?></span>
</div>

<div class="live-quiz-manager">
<section class="card live-manager-card live-launch-card">
<div class="section-title"><div><span class="eyebrow">ЗАПУСК</span><h2>Нова гра</h2></div><span class="live-manager-icon">🚀</span></div>
<p class="muted">Після запуску відкриється окремий екран ведучого з великим QR-кодом і PIN. Учні грають на своїх телефонах.</p>
<form method="post" action="<?=url('live-launch/'.$quiz['id'])?>" class="stack live-launch-settings" id="live-launch-form"><input type="hidden" name="csrf" value="<?=csrf()?>">
<label>Формат змагання<select name="team_mode" id="live-team-mode"><option value="individual">Індивідуальна гра</option><option value="teams">Командне змагання</option></select></label>
<div id="live-team-play-mode-wrap" hidden><label>Режим командної гри<select name="team_play_mode"><option value="parallel">Командне змагання — усі відповідають одночасно</option><option value="relay">Командна естафета — по черзі</option><option value="race">Гонка команд — прогрес за правильні відповіді</option></select></label></div>
<div id="live-team-settings" hidden class="card live-team-settings">
  <div class="grid2"><label>Розподіл учасників<select name="team_distribution"><option value="auto">Автоматично порівну</option><option value="manual">Вручну ведучим</option></select></label><label>Кількість команд (2–8)<input type="number" name="team_count" min="2" max="8" value="2"></label></div>
  <div class="live-team-names"><b>Назви та кольори команд</b><?php $teamColors=['#e05252','#3685d6','#2f9d72','#9a63c8','#e28a35','#209da5','#c44e8b','#718096'];for($i=0;$i<8;$i++): ?><div class="grid2 live-team-name-row" data-team-row="<?=$i+1?>"><label>Команда <?=$i+1?><input name="team_name[]" maxlength="60" value="Команда <?=$i+1?>"></label><label>Колір<input type="color" name="team_color[]" value="<?=$teamColors[$i]?>"></label></div><?php endfor; ?></div>
  <p class="muted">Для старту потрібно щонайменше 2 команди з мінімум 2 учасниками в кожній.</p>
</div>
<div class="live-scoring-settings"><label>Максимум за завдання — 1000 балів<input type="number" name="points_correct" min="0" max="1000" value="1000"></label><p class="muted">70% балів дає правильність, ще до 30% — швидкість виконання.</p></div>
<button class="btn primary live-launch-btn" id="live-launch-submit" type="submit">🚀 Запустити нову гру</button><span class="muted" id="live-launch-status" role="status"></span></form>
<script>(function(){const mode=document.getElementById('live-team-mode'),box=document.getElementById('live-team-settings'),count=box?.querySelector('[name="team_count"]');function sync(){if(!box)return;box.hidden=mode.value!=='teams';const relayWrap=document.getElementById('live-team-play-mode-wrap');if(relayWrap)relayWrap.hidden=mode.value!=='teams';const n=Math.max(2,Math.min(8,Number(count?.value||2)));box.querySelectorAll('[data-team-row]').forEach(row=>row.hidden=Number(row.dataset.teamRow)>n);}mode?.addEventListener('change',sync);count?.addEventListener('input',sync);sync();const form=document.getElementById('live-launch-form'),submit=document.getElementById('live-launch-submit'),status=document.getElementById('live-launch-status');form?.addEventListener('submit',()=>{if(submit){submit.disabled=true;submit.textContent='⏳ Створюємо кімнату…';}if(status)status.textContent='Готуємо PIN і екран ведучого…';});})();</script>
</section>

<?php
$closedCardsQuestion = null;
foreach ($questions as $candidateQuestion) {
    $candidatePayload = json_decode((string)($candidateQuestion['payload_json'] ?? ''), true);
    if (is_array($candidatePayload) && is_array($candidatePayload['cards'] ?? null)) {
        $closedCardsQuestion = $candidateQuestion;
        break;
    }
}
$isClosedCardsLive = $closedCardsQuestion !== null;
$closedCardsPayload = $isClosedCardsLive ? json_decode((string)($closedCardsQuestion['payload_json'] ?? ''), true) : [];
$closedCardsList = is_array($closedCardsPayload['cards'] ?? null) ? $closedCardsPayload['cards'] : [];
if (function_exists('live_normalize_closed_cards')) $closedCardsList = live_normalize_closed_cards($closedCardsList);
?>
<section class="card live-manager-card">
<?php if($isClosedCardsLive): ?>
  <div class="section-title"><div><h2>Закриті картки</h2><p class="muted">Один ігровий раунд · <?=count($closedCardsList)?> карток · <?=e((string)$closedCardsQuestion['time_limit'])?> секунд</p></div><b><?=count($closedCardsList)?></b></div>
  <p class="muted">Картки не мають підписів на закритій стороні. Учні відкривають їх натисканням, а вміст показується всередині картки.</p>
<?php else: ?>
  <div class="section-title"><h2>Запитання квізу</h2><b><?=count($questions)?></b></div><div class="live-question-summary">
  <?php foreach($questions as $i=>$q): ?><div class="live-summary-row"><span class="live-summary-num"><?=($i+1)?></span><div class="grow"><b><?=e($q['prompt'])?></b><p class="muted"><?=e((string)$q['time_limit'])?> с<?php if($q['image_url']): ?> · 🖼️ зображення<?php endif; ?></p></div></div><?php endforeach; ?>
  </div>
<?php endif; ?>
</section>
</div>
