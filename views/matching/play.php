<?php
$matchingAnswerMap = [];
foreach ($pairs as $pair) {
    $matchingAnswerMap[(string)(int)$pair['id']] = (string)$pair['answer'];
}
$matchSettings = qs_interaction_settings_for_row($set ?? [], 'matching');
$answers = $pairs;
if (!empty($matchSettings['shuffle_on_start'])) {
    shuffle($answers);
}
?>
<div class="page-head"><div><span class="eyebrow">ІНТЕРАКТИВНА ВПРАВА</span><h1><?=e($set['title'])?></h1><p class="muted"><?=e($set['description'])?></p></div><?php if(in_array((string)($me['role']??''),['teacher','admin'],true)): ?><form method="post" action="<?=url('live-from-matching/'.$set['id'])?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button type="submit" class="btn primary">⚡ Запустити це зіставлення в Live</button></form><?php endif; ?></div>
<div class="notice matching-drag-instruction">
  Перетягніть <b>питання до відповіді</b> або натисніть по черзі на два елементи, щоб створити пару. Вже встановлені пари можна змінювати або роз’єднувати до натискання «Завершити».
</div>
<div class="matching-game" id="matching-game" aria-label="Вправа на зіставлення" data-interaction-settings="<?=e(json_encode($matchSettings, JSON_UNESCAPED_UNICODE))?>">
  <div class="matching-column" data-col="question">
    <div class="matching-column-title">Питання</div>
    <?php foreach ($pairs as $idx => $p): ?>
      <div class="match-card question-block" data-id="<?=(int)$p['id']?>" data-index="<?=$idx+1?>" tabindex="0" role="button" aria-label="Питання: <?=e($p['prompt'])?>">
        <span class="match-grip" aria-hidden="true">⠿</span>
        <span class="match-pair-badge" data-badge-for="q-<?=(int)$p['id']?>" hidden></span>
        <span class="match-card-content">
          <?php if (!empty($p['prompt_image_path'])): ?><img class="match-image" src="<?=e(asset_url($p['prompt_image_path']))?>" alt=""><?php endif; ?>
          <?=e($p['prompt'])?>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="matching-column" data-col="answer">
    <div class="matching-column-title">Відповіді</div>
    <?php foreach ($answers as $p): ?>
      <div class="match-card answer-block" data-id="<?=(int)$p['id']?>" tabindex="0" role="button" aria-label="Відповідь: <?=e($p['answer'])?>">
        <span class="match-grip" aria-hidden="true">⠿</span>
        <span class="match-pair-badge" data-badge-for="a-<?=(int)$p['id']?>" hidden></span>
        <span class="match-card-content">
          <?php if (!empty($p['answer_image_path'])): ?><img class="match-image" src="<?=e(asset_url($p['answer_image_path']))?>" alt=""><?php endif; ?>
          <?=e($p['answer'])?>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<div class="matching-progress" aria-live="polite"><span id="match-count">0</span> / <?=count($pairs)?> пар з’єднано</div>
<div class="qs-inline-actions" style="margin-top:20px">
  <button type="button" class="btn primary" id="finishMatching">Завершити</button>
  <button type="button" class="btn ghost" id="resetMatching">Скинути пари</button>
  <a class="btn ghost" href="<?=url('course/'.$set['course_id'])?>">← Повернутися до курсу</a>
</div>
<script src="<?=e(base_url().'/public/js/qs-drag-sort.js?v=7')?>"></script>
<script>
(() => {
  'use strict';
  const game = document.getElementById('matching-game');
  const countNode = document.getElementById('match-count');
  const finishButton = document.getElementById('finishMatching');
  const resetButton = document.getElementById('resetMatching');
  if (!game || !finishButton) return;

  const settings = window.QSDragSort?.parseSettings(game) || {
    allow_move: true, allow_reorder: true, allow_swap: true, allow_cross_zone: true, allow_return: true
  };
  const total = game.querySelectorAll('.question-block').length;
  const pairMap = new Map(); // questionId -> answerId
  const answerToQuestion = new Map(); // answerId -> questionId
  let selected = null;
  let activeDrag = null;
  let suppressClickUntil = 0;
  const correctAnswers = <?=json_encode((object)$matchingAnswerMap, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;

  function clearSelection() {
    game.querySelectorAll('.match-card.selected').forEach(card => card.classList.remove('selected'));
    selected = null;
  }

  function selectCard(card) {
    if (!card || !settings.allow_move) return;
    clearSelection();
    selected = card;
    card.classList.add('selected');
  }

  function syncUI() {
    const questions = [...game.querySelectorAll('.question-block')];
    const answers = [...game.querySelectorAll('.answer-block')];
    const qIndexMap = new Map();
    questions.forEach((q, idx) => qIndexMap.set(String(q.dataset.id), idx + 1));

    questions.forEach(q => {
      const qid = String(q.dataset.id);
      const pairedAid = pairMap.get(qid);
      const badge = q.querySelector('.match-pair-badge');
      q.classList.toggle('is-paired', Boolean(pairedAid));
      if (badge) {
        badge.hidden = !pairedAid;
        badge.textContent = pairedAid ? String(qIndexMap.get(qid) || '') : '';
      }
    });

    answers.forEach(a => {
      const aid = String(a.dataset.id);
      const pairedQid = answerToQuestion.get(aid);
      const badge = a.querySelector('.match-pair-badge');
      a.classList.toggle('is-paired', Boolean(pairedQid));
      if (badge) {
        badge.hidden = !pairedQid;
        badge.textContent = pairedQid ? String(qIndexMap.get(pairedQid) || '') : '';
      }
    });

    countNode.textContent = String(pairMap.size);
    finishButton.textContent = pairMap.size === total ? 'Завершити · усі пари з’єднано' : 'Завершити';
  }

  function unpairQuestion(qid) {
    const oldAid = pairMap.get(qid);
    if (oldAid) {
      pairMap.delete(qid);
      answerToQuestion.delete(oldAid);
    }
  }

  function unpairAnswer(aid) {
    const oldQid = answerToQuestion.get(aid);
    if (oldQid) {
      answerToQuestion.delete(aid);
      pairMap.delete(oldQid);
    }
  }

  function setPair(question, answer) {
    if (!question || !answer) return false;
    const qid = String(question.dataset.id);
    const aid = String(answer.dataset.id);
    if (pairMap.get(qid) === aid) {
      if (settings.allow_return) {
        unpairQuestion(qid);
        syncUI();
      }
      clearSelection();
      return true;
    }
    unpairQuestion(qid);
    unpairAnswer(aid);
    pairMap.set(qid, aid);
    answerToQuestion.set(aid, qid);
    question.classList.add('match-success');
    answer.classList.add('match-success');
    window.setTimeout(() => {
      question.classList.remove('match-success');
      answer.classList.remove('match-success');
    }, 350);
    clearSelection();
    syncUI();
    return true;
  }

  function swapInSameColumn(first, second) {
    if (!settings.allow_reorder && !settings.allow_swap) return false;
    if (!first || !second || first === second) return false;
    const sameQ = first.classList.contains('question-block') && second.classList.contains('question-block');
    const sameA = first.classList.contains('answer-block') && second.classList.contains('answer-block');
    if (!sameQ && !sameA) return false;
    window.QSDragSort?.swapNodes(first, second);
    clearSelection();
    syncUI();
    return true;
  }

  function pairOrReorder(first, second) {
    if (!first || !second || first === second) return;
    if (first.classList.contains('question-block') && second.classList.contains('answer-block')) {
      setPair(first, second);
    } else if (first.classList.contains('answer-block') && second.classList.contains('question-block')) {
      setPair(second, first);
    } else if (activeDrag?.moved && (settings.allow_reorder || settings.allow_swap)) {
      swapInSameColumn(first, second);
    } else {
      selectCard(second);
    }
  }

  function findCardAt(x, y) {
    const under = document.elementFromPoint(x, y);
    return under?.closest('.match-card') || null;
  }

  function canDropTarget(source, target) {
    if (!source || !target || source === target) return false;
    const opp = (source.classList.contains('question-block') && target.classList.contains('answer-block')) ||
      (source.classList.contains('answer-block') && target.classList.contains('question-block'));
    if (opp) return settings.allow_cross_zone !== false;
    return Boolean(settings.allow_reorder || settings.allow_swap);
  }

  function createGhost(source, x, y) {
    const rect = source.getBoundingClientRect();
    const ghost = source.cloneNode(true);
    ghost.classList.remove('selected', 'matched', 'dragging', 'drop-target');
    ghost.classList.add('match-drag-ghost');
    ghost.style.width = `${rect.width}px`;
    ghost.style.height = `${rect.height}px`;
    ghost.style.left = `${x - activeDrag.offsetX}px`;
    ghost.style.top = `${y - activeDrag.offsetY}px`;
    document.body.appendChild(ghost);
    activeDrag.ghost = ghost;
    source.classList.add('dragging');
  }

  function clearDrag() {
    game.querySelectorAll('.match-card.drop-target').forEach(card => card.classList.remove('drop-target'));
    if (activeDrag?.ghost) activeDrag.ghost.remove();
    if (activeDrag?.source) activeDrag.source.classList.remove('dragging');
    document.body.style.userSelect = '';
    activeDrag = null;
  }

  function onPointerDown(event) {
    if (!settings.allow_move) return;
    const source = event.target.closest('.match-card');
    if (!source || activeDrag) return;
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    if (event.pointerType !== 'mouse' && !event.target.closest('.match-grip')) return;

    const rect = source.getBoundingClientRect();
    activeDrag = {
      pointerId: event.pointerId,
      source,
      startX: event.clientX,
      startY: event.clientY,
      offsetX: event.clientX - rect.left,
      offsetY: event.clientY - rect.top,
      moved: false,
      ghost: null
    };
    try { source.setPointerCapture(event.pointerId); } catch (_) {}
  }

  function onPointerMove(event) {
    if (!activeDrag || activeDrag.pointerId !== event.pointerId) return;
    const drag = activeDrag;
    if (!drag.moved && Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) > 6) {
      drag.moved = true;
      createGhost(drag.source, event.clientX, event.clientY);
      document.body.style.userSelect = 'none';
    }
    if (!drag.moved) return;
    if (event.cancelable) event.preventDefault();
    drag.ghost.style.left = `${event.clientX - drag.offsetX}px`;
    drag.ghost.style.top = `${event.clientY - drag.offsetY}px`;

    game.querySelectorAll('.match-card.drop-target').forEach(card => card.classList.remove('drop-target'));
    const target = findCardAt(event.clientX, event.clientY);
    if (canDropTarget(drag.source, target)) target.classList.add('drop-target');
  }

  function onPointerUp(event) {
    if (!activeDrag || activeDrag.pointerId !== event.pointerId) return;
    const drag = activeDrag;
    if (drag.moved && event.type !== 'pointercancel') {
      const target = findCardAt(event.clientX, event.clientY);
      if (canDropTarget(drag.source, target)) {
        pairOrReorder(drag.source, target);
      }
      suppressClickUntil = Date.now() + 650;
    }
    clearDrag();
  }

  game.addEventListener('pointerdown', onPointerDown);
  window.addEventListener('pointermove', onPointerMove, { passive: false });
  window.addEventListener('pointerup', onPointerUp);
  window.addEventListener('pointercancel', onPointerUp);

  game.addEventListener('click', event => {
    const card = event.target.closest('.match-card');
    if (!card) return;
    if (Date.now() < suppressClickUntil) {
      suppressClickUntil = 0;
      event.preventDefault();
      return;
    }
    if (!selected) {
      selectCard(card);
      return;
    }
    if (selected === card) {
      // Second click on already-paired card unpairs it when allow_return is enabled
      const id = String(card.dataset.id);
      if (settings.allow_return) {
        if (card.classList.contains('question-block') && pairMap.has(id)) {
          unpairQuestion(id);
          syncUI();
        } else if (card.classList.contains('answer-block') && answerToQuestion.has(id)) {
          unpairAnswer(id);
          syncUI();
        }
      }
      clearSelection();
      return;
    }
    pairOrReorder(selected, card);
  });

  game.addEventListener('keydown', event => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    const card = event.target.closest('.match-card');
    if (!card) return;
    event.preventDefault();
    card.click();
  });

  resetButton?.addEventListener('click', () => {
    pairMap.clear();
    answerToQuestion.clear();
    clearSelection();
    syncUI();
  });

  finishButton.addEventListener('click', () => {
    const payload = [...game.querySelectorAll('.question-block')].map(question => {
      const qid = String(question.dataset.id);
      const pairedAid = pairMap.get(qid);
      return { id: Number(qid), answer: pairedAid ? String(correctAnswers[pairedAid] || '') : '' };
    });
    const form = document.createElement('form');
    form.method = 'post';
    form.action = <?=json_encode(url('attempt-save/'.$set['id']))?>;
    const fields = {
      csrf: <?=json_encode(csrf())?>,
      mode: 'matching',
      answers: JSON.stringify(payload)
    };
    Object.entries(fields).forEach(([name, value]) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = value;
      form.appendChild(input);
    });
    document.body.appendChild(form);
    finishButton.disabled = true;
    finishButton.textContent = 'Зберігаємо результат…';
    form.submit();
  });

  syncUI();
})();
</script>
