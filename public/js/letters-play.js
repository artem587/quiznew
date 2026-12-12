(() => {
  'use strict';
  const root = document.getElementById('lettersPlay');
  const form = document.getElementById('lettersAnswerForm');
  if (!root || !form) return;

  const cards = [...root.querySelectorAll('.letters-task-card')];
  const progressText = document.getElementById('lettersProgressText');
  const progressFill = document.getElementById('lettersProgressFill');
  const payload = document.getElementById('lettersAnswersPayload');
  const notice = document.getElementById('lettersFinishNotice');

  function answerText(card) {
    return [...card.querySelector('.letters-answer-zone').querySelectorAll('[data-char]')]
      .map(tile => tile.dataset.char || '').join('');
  }

  function updateCard(card) {
    const answer = card.querySelector('.letters-answer-zone');
    const bank = card.querySelector('.letters-tile-bank');
    const selected = answerText(card);
    answer.querySelectorAll(':scope > .letters-tile').forEach(tile => {
      tile.classList.add('is-in-answer');
      tile.setAttribute('aria-pressed', 'true');
    });
    bank.querySelectorAll(':scope > .letters-tile').forEach(tile => {
      tile.classList.remove('is-in-answer');
      tile.setAttribute('aria-pressed', 'false');
    });
    const complete = selected.length > 0 && bank.querySelectorAll('.letters-tile').length === 0;
    const state = card.querySelector('.letters-task-state');
    state.textContent = complete ? 'Готово' : (selected.length ? 'У процесі' : 'Не розпочато');
    state.classList.toggle('is-active', selected.length > 0);
    state.classList.toggle('is-complete', complete);
    const checkButton=card.querySelector('[data-check-letters]');
    if(checkButton && card.dataset.checked!=='1') checkButton.disabled=!complete;
    updateProgress();
    const finish=document.getElementById('lettersFinish');
    if(finish) finish.disabled=cards.some(x=>x.dataset.checked!=='1');
  }

  function updateProgress() {
    const done = cards.filter(card => {
      const answer = card.querySelector('.letters-answer-zone');
      const bank = card.querySelector('.letters-tile-bank');
      return answer.querySelectorAll('.letters-tile').length > 0 && bank.querySelectorAll('.letters-tile').length === 0;
    }).length;
    progressText.textContent = `Виконано ${done} із ${cards.length}`;
    progressFill.style.width = `${cards.length ? done / cards.length * 100 : 0}%`;
  }

  function moveTile(tile, destination, point = null) {
    if (!tile || !destination || tile.disabled) return false;
    const card = tile.closest('.letters-task-card');
    if (!card || destination.closest('.letters-task-card') !== card) return false;

    tile.classList.remove('is-picked', 'is-dragging');
    tile.removeAttribute('aria-grabbed');

    if (point && tile.parentElement === destination) {
      const others = [...destination.querySelectorAll('.letters-tile')].filter(item => item !== tile);
      let before = null;
      for (const sibling of others) {
        const rect = sibling.getBoundingClientRect();
        const isBefore = point.y < rect.top + rect.height / 2 ||
          (Math.abs(point.y - (rect.top + rect.height / 2)) <= rect.height / 2 && point.x < rect.left + rect.width / 2);
        if (isBefore) { before = sibling; break; }
      }
      destination.insertBefore(tile, before);
    } else {
      destination.appendChild(tile);
    }

    card.querySelector('.letters-task-feedback').textContent = '';
    updateCard(card);
    return true;
  }

  // Pointer drag is shared with closed-card tasks and Live so the same
  // insertion rules work with mouse, pen and touch. Every tile keeps its own
  // DOM identity, including repeated letters.
  const interactionSettings = window.QSDragSort?.parseSettings(root);
  const dragControllers = cards.map(card => window.QSDragSort?.mountPointer({
    root: card,
    settings: interactionSettings,
    zoneSelector: '.letters-answer-zone, .letters-tile-bank',
    tileSelector: '.letters-tile',
    onChange: ({ tile }) => {
      const owner = tile?.closest('.letters-task-card');
      if (!owner) return;
      owner.querySelector('.letters-task-feedback').textContent = '';
      updateCard(owner);
    }
  })).filter(Boolean);

  // QSDragSort owns tile click/tap and pointer drag. Keep only the clear action
  // here so a single tap cannot be processed by two independent handlers.
  root.addEventListener('click', event => {
    const clear = event.target.closest('.letters-clear');
    if (clear) {
      const card = clear.closest('.letters-task-card');
      const bank = card.querySelector('.letters-tile-bank');
      const answer = card.querySelector('.letters-answer-zone');
      [...answer.querySelectorAll('.letters-tile')].forEach(tileNode => moveTile(tileNode, bank));
      card.querySelector('.letters-task-feedback').textContent = 'Відповідь очищено.';
    }
  });

  cards.forEach(card => {
    updateCard(card);
    const button=card.querySelector('[data-check-letters]'),feedback=card.querySelector('[data-check-feedback]');
    button?.addEventListener('click',async()=>{
      const bank=card.querySelector('.letters-tile-bank');
      if(bank.querySelectorAll('.letters-tile').length){feedback.textContent='Перемістіть усі літери у поле відповіді.';return;}
      const answer=answerText(card);if(!answer.trim()){feedback.textContent='Спочатку складіть відповідь.';return;}
      button.disabled=true;button.textContent='Перевіряємо…';
      const csrfToken=form.querySelector('input[name="csrf"]')?.value||document.body?.dataset?.csrfToken||'';const fd=new FormData();fd.append('csrf',csrfToken);fd.append('mode','letters');fd.append('quiz_id',String(root.dataset.quizId));fd.append('item_id',card.dataset.itemId);fd.append('answer',answer);
      try{const r=await fetch(root.dataset.checkUrl,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.error||'Перевірка не вдалася');
        card.dataset.checked='1';feedback.classList.add(d.correct?'is-correct':'is-wrong');feedback.textContent=d.correct?'+1 бал':'0 балів';
        card.querySelectorAll('.letters-tile,.letters-clear').forEach(x=>x.disabled=true);button.textContent='Перевірено';updateCard(card);
      }catch(e){button.disabled=false;button.textContent='✓ Перевірити результат';feedback.textContent=e.message;}
    });
  });

  form.addEventListener('submit', event => {
    if(cards.some(card=>card.dataset.checked!=='1')){event.preventDefault();notice.textContent='Перевірте кожне завдання перед завершенням.';return;}
    const incomplete = cards.find(card => {
      const answer = card.querySelector('.letters-answer-zone');
      const bank = card.querySelector('.letters-tile-bank');
      return answer.querySelectorAll('.letters-tile').length === 0 || bank.querySelectorAll('.letters-tile').length > 0;
    });
    if (incomplete) {
      event.preventDefault();
      incomplete.querySelector('.letters-task-feedback').textContent = 'Перетягніть усі літери й пробіли у поле відповіді.';
      incomplete.scrollIntoView({ behavior: 'smooth', block: 'center' });
      notice.textContent = 'У кожному завданні потрібно використати всі перемішані плитки.';
      return;
    }
    const answers = cards.map(card => ({ id: Number(card.dataset.itemId), answer: answerText(card) }));
    payload.value = JSON.stringify(answers);
    const finish = document.getElementById('lettersFinish');
    finish.disabled = true;
    finish.textContent = 'Перевіряємо відповіді…';
  });
})();
