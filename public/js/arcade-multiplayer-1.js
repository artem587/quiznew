(() => {
  'use strict';
  const root = document.getElementById('arcadeDuel');
  if (!root) return;
  const stateUrl = root.dataset.stateUrl;
  const answerUrl = root.dataset.answerUrl;
  const nextUrl = root.dataset.nextUrl || '';
  const csrf = root.dataset.csrf;
  const moleNextButton = document.getElementById('arcadeMoleNextButton');
  const moleTeacherStatus = document.getElementById('arcadeMoleTeacherStatus');
  const template = root.dataset.template || 'race';
  const lobby = document.getElementById('arcadeLobby');
  const live = document.getElementById('arcadeLive');
  const finished = document.getElementById('arcadeFinished');
  const choices = document.getElementById('arcadeAnswerChoices');
  const feedback = document.getElementById('arcadeDuelFeedback');
  const prompt = document.getElementById('arcadeQuestionPrompt');
  const image = document.getElementById('arcadeQuestionImage');
  const timer = document.getElementById('arcadeTimer');
  const timerFill = document.getElementById('arcadeTimerFill');
  const myCorrect = document.getElementById('arcadeMyCorrect');
  const myFast = document.getElementById('arcadeMyFast');
  const myWrong = document.getElementById('arcadeMyWrong');
  const myMissed = document.getElementById('arcadeMyMissed');
  const copyButton = document.getElementById('arcadeCopyCode');
  const copyLinkButton = document.getElementById('arcadeCopyLink');
  const matchCode = document.getElementById('arcadeShareCode');
  const joinUrl = root.dataset.joinUrl || '';
  const playersById = new Map();
  let currentIndex = -1;
  let total = 0;
  let selfPlayerId = null;
  let myPlayerSlot = null;
  let answeredIndex = -1;
  let lastRenderedStatus = '';
  let inFlight = false;
  let pollHandle = 0;
  let currentRemaining = 20000;
  let remainingAt = 0;
  let moleHideTimer = 0;
  let moleWaveTimer = 0;
  let moleIsShowing = false;
  let moleCycleToken = 0;
  let moleCells = [];
  let moleWaveNumber = 0;
  // Each answer is shown in its own turn instead of displaying all animals at once.
  let moleWavePlan = [];
  let moleWaveCursor = 0;
  let moleWaveAnimals = [];
  let moleQuestionOptions = [];
  let previousMoleAnswerPositions = new Map();
  let moleRoundClosed = false;
  let moleNextInFlight = false;
  let moleMatchPlaying = true;
  let finishTransitionStarted = false;

  const byId = id => document.getElementById(id);
  const safe = value => String(value == null ? '' : value);
  const setPercent = (el, value) => { if (el) el.style.width = `${Math.max(0, Math.min(100, value))}%`; };

  if (copyButton) copyButton.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(safe(matchCode?.textContent).trim());
      copyButton.textContent = 'Код скопирован ✓';
    } catch (_) {
      const text = safe(matchCode?.textContent).trim();
      const input = document.createElement('textarea');
      input.value = text; document.body.appendChild(input); input.select();
      try { document.execCommand('copy'); copyButton.textContent = 'Код скопирован ✓'; }
      catch (_) { copyButton.textContent = text; }
      input.remove();
    }
  });
  if (copyLinkButton) copyLinkButton.addEventListener('click', async () => {
    const original = copyLinkButton.textContent;
    try {
      if (navigator.share && /Android|iPhone|iPad/i.test(navigator.userAgent)) {
        await navigator.share({ title: 'QuizSpace Arcade — приглашение в матч', text: 'Подключайтесь ко мне в QuizSpace Arcade', url: joinUrl });
        copyLinkButton.textContent = 'Ссылка отправлена ✓';
      } else {
        try { await navigator.clipboard.writeText(joinUrl); }
        catch (_) {
          const field = document.createElement('textarea'); field.value = joinUrl; document.body.appendChild(field); field.select();
          const copied = document.execCommand('copy'); field.remove(); if (!copied) throw new Error('copy failed');
        }
        copyLinkButton.textContent = 'Ссылка скопирована ✓';
      }
    } catch (_) {
      copyLinkButton.textContent = 'Не удалось скопировать';
    }
    window.setTimeout(() => { copyLinkButton.textContent = original; }, 2400);
  });

  async function advanceMoleQuestion() {
    if (template !== 'mole' || !moleNextButton || moleNextInFlight || !nextUrl || currentIndex < 0) return;
    moleNextInFlight = true;
    moleNextButton.disabled = true;
    moleNextButton.textContent = 'Переключаем…';
    if (moleTeacherStatus) moleTeacherStatus.textContent = 'Синхронизируем следующий вопрос для всех участников…';
    try {
      const body = new URLSearchParams({ csrf, expected_index: String(currentIndex) });
      const response = await fetch(nextUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
        body
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.error || 'Не удалось переключить вопрос.');
      await poll();
    } catch (error) {
      if (moleTeacherStatus) moleTeacherStatus.textContent = error.message || 'Не удалось переключить вопрос.';
      await poll();
    } finally {
      moleNextInFlight = false;
      if (moleNextButton) {
        // Keep the final button disabled after the last question has completed.
        moleNextButton.disabled = !moleMatchPlaying;
        moleNextButton.textContent = currentIndex >= 0 && currentIndex + 1 >= total ? 'Завершить игру' : 'Следующий вопрос →';
      }
    }
  }
  if (moleNextButton) moleNextButton.addEventListener('click', advanceMoleQuestion);

  function updateMoleTeacherPanel(data) {
    if (!moleNextButton) return;
    const isPlaying = data.status === 'playing';
    moleMatchPlaying = isPlaying;
    moleNextButton.disabled = !isPlaying || moleNextInFlight;
    moleNextButton.textContent = Number(data.question_number || 0) >= Number(data.total || 0) ? 'Завершить игру' : 'Следующий вопрос →';
    const activePlayers = Number(data.round_answered_count || 0);
    const participants = Number(data.round_player_count || 0);
    const hits = Number(data.round_total_hits || 0);
    const correctHits = Number(data.round_correct_hits || 0);
    const wrongHits = Number(data.round_wrong_hits || 0);
    if (!moleTeacherStatus) return;
    if (!isPlaying) moleTeacherStatus.textContent = 'Матч завершён.';
    else if (data.round_closed) moleTeacherStatus.textContent = `Время вышло: ${hits} попаданий, из них ${correctHits} верных и ${wrongHits} ошибок. Нажмите «Следующий вопрос».`;
    else moleTeacherStatus.textContent = `Попаданий за раунд: ${hits} · верных: ${correctHits} · ошибок: ${wrongHits}. Уже били: ${activePlayers} из ${participants}. Можно продолжать или переключить вопрос.`;
  }

  const laneRoot = byId('arcadePlayerLanes');
  const laneElements = new Map();

  function makeEl(tag, className, text) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined) el.textContent = text;
    return el;
  }

  function createPlayerLane(player) {
    const key = player.is_ghost ? 'ghost' : String(Number(player.player_slot));
    if (laneElements.has(key)) return laneElements.get(key);
    // One shared world is rendered for the whole match. Player rows are compact
    // status chips only; they must never create their own game viewport/canvas.
    const lane = makeEl('article', 'arcade-duel-lane arcade-player-chip');
    lane.dataset.slot = String(player.player_slot);
    lane.dataset.playerKey = key;
    lane.dataset.ghost = player.is_ghost ? '1' : '0';

    const top = makeEl('div', 'arcade-duel-player');
    const avatar = makeEl('span', 'arcade-duel-avatar', player.avatar || '🏁');
    const name = makeEl('b', 'arcade-player-name', player.display_name || `Игрок ${player.player_slot}`);
    const score = makeEl('strong', 'arcade-player-score', '0');
    top.append(avatar, name, score);
    lane.append(top);

    const track = makeEl('div', 'arcade-duel-track');
    const fill = makeEl('span', 'arcade-duel-track-fill');
    const token = makeEl('i', 'arcade-duel-token', player.avatar || '🏁');
    track.append(fill, token);
    lane.append(track);

    if (template === 'bird') {
      const lives = makeEl('div', 'arcade-bird-lives');
      lives.setAttribute('aria-label', 'Три жизни птицы');
      for (let heart = 0; heart < 3; heart++) lives.append(makeEl('span', 'arcade-bird-heart', '♥'));
      lane.append(lives);
    }
    lane.append(makeEl('small', 'arcade-player-state', 'Готовится'));
    laneRoot.append(lane);
    laneElements.set(key, lane);
    return lane;
  }

  function updatePlayerLane(player) {
    const key = player.is_ghost ? 'ghost' : String(Number(player.player_slot));
    const lane = createPlayerLane(player);
    lane.querySelector('.arcade-duel-avatar').textContent = player.avatar || '🏁';
    lane.querySelector('.arcade-player-name').textContent = player.display_name || player.account_name || (player.is_ghost ? 'ИИ-призрак' : `Игрок ${player.player_slot}`);
    lane.querySelector('.arcade-player-score').textContent = safe(player.score);
    const target = Math.max(5, total * 5);
    let percent = (Number(player.progress) / target) * 100;
    if (template === 'mole') percent = (Number(player.correct_count || 0) / Math.max(1, total)) * 100;
    if (template === 'race') percent = 8 + percent * 0.88 - Math.min(8, Number(player.wrong_count) || 0) * 2;
    percent = Math.max(1, Math.min(96, percent));
    lane.style.setProperty('--race-progress', `${percent}%`);
    const fill = lane.querySelector('.arcade-duel-track-fill');
    const token = lane.querySelector('.arcade-duel-token');
    setPercent(fill, percent);
    if (token) { token.textContent = player.avatar || '🏁'; token.style.left = `calc(${percent}% - 12px)`; }
    if (template === 'bird') {
      const lives = Math.max(0, Number(player.lives ?? (3 - Number(player.wrong_count || 0))));
      lane.querySelectorAll('.arcade-bird-heart').forEach((heart, index) => heart.classList.toggle('is-lost', index >= lives));
      lane.classList.toggle('is-eliminated', lives <= 0);
    }
    const state = lane.querySelector('.arcade-player-state');
    if (template === 'bird' && (player.eliminated || Number(player.wrong_count || 0) >= 3)) {
      state.textContent = 'Полёт завершён · 0 жизней';
      state.classList.remove('is-correct'); state.classList.add('is-wrong');
    } else if (template === 'mole' && Number(player.round_hit_count || 0) > 0) {
      state.textContent = `Попаданий ${Number(player.round_correct_hits || 0)} верных · ${Number(player.round_wrong_hits || 0)} ошибок`;
      state.classList.toggle('is-correct', Number(player.round_correct_hits || 0) > 0);
      state.classList.toggle('is-wrong', Number(player.round_wrong_hits || 0) > 0 && Number(player.round_correct_hits || 0) === 0);
    } else if (template === 'mole' && player.last_answer_index === currentIndex && player.last_answer_missed) {
      state.textContent = '⌛ Пропуск';
      state.classList.remove('is-correct'); state.classList.add('is-wrong');
    } else if (player.last_answer_index === currentIndex && player.last_is_correct !== null) {
      state.textContent = player.last_is_correct ? '✓ Ответил правильно' : '✕ Ошибка';
      state.classList.toggle('is-correct', !!player.last_is_correct);
      state.classList.toggle('is-wrong', !player.last_is_correct);
    } else if (player.is_ghost) {
      state.textContent = player.last_answer_index === currentIndex ? 'ИИ сделал ход' : 'ИИ выбирает ответ…';
      state.classList.remove('is-correct', 'is-wrong');
    } else {
      state.textContent = 'Думает над ответом…';
      state.classList.remove('is-correct', 'is-wrong');
    }
    lane.dataset.progress = String(player.progress || 0);
    lane.dataset.correct = String(player.correct_count || 0);
    lane.dataset.team = (Number(player.player_slot) % 2 === 0 || player.is_ghost) ? 'red' : 'blue';
    if (player.is_self) {
      selfPlayerId = Number(player.id);
      myPlayerSlot = Number(player.player_slot);
      if (myCorrect) myCorrect.textContent = safe(player.correct_count);
      if (myFast) myFast.textContent = safe(player.fast_count);
      if (myWrong) myWrong.textContent = safe(player.error_count ?? player.wrong_count ?? 0);
      if (myMissed) myMissed.textContent = safe(player.missed_count ?? 0);
    }
    playersById.set(key, player);
  }

  function renderPlayers(players) {
    playersById.clear();
    const renderedKeys = new Set();
    (players || []).forEach(player => {
      updatePlayerLane(player);
      renderedKeys.add(player.is_ghost ? 'ghost' : String(Number(player.player_slot)));
    });
    for (const [key, lane] of laneElements) {
      if (!renderedKeys.has(key)) {
        lane.remove(); laneElements.delete(key);
      }
    }
    const realCount = (players || []).filter(player => !player.is_ghost).length;
    const launchButton = byId('arcadeLaunchButton');
    if (launchButton) {
      launchButton.disabled = realCount < 1;
      launchButton.textContent = realCount < 1 ? '▶ Начать игру (ожидаем игрока)' : `▶ Начать игру · ${realCount} ${realCount === 1 ? 'игрок' : 'игроков'}`;
    }
    const self = (players || []).find(player => player.is_self);
    const livesHud = byId('arcadeLivesHud');
    const livesHearts = byId('arcadeLivesHearts');
    if (livesHud && livesHearts && template === 'bird') {
      const lives = Math.max(0, Number(self?.lives ?? (3 - Number(self?.wrong_count || 0))));
      livesHearts.textContent = `${'♥ '.repeat(lives)}${'♡ '.repeat(3 - lives)}`.trim();
      livesHud.classList.toggle('is-depleted', lives <= 0);
    }
    const rivals = (players || []).filter(player => !player.is_self);
    const opponentLabel = byId('arcadeOpponentState');
    if (opponentLabel) {
      if (realCount === 1 && rivals.some(player => player.is_ghost)) opponentLabel.textContent = 'С вами соревнуется ИИ-призрак';
      else if (realCount <= 1) opponentLabel.textContent = 'Одиночный матч';
      else opponentLabel.textContent = `Участников в матче: ${realCount}`;
    }
    const lobbyLine = byId('arcadeLobbyPlayers');
    if (lobbyLine) {
      lobbyLine.textContent = realCount === 0 ? 'Матч создан. Подключите учеников по QR-коду или ссылке.'
        : `Подключено игроков: ${realCount}. ${realCount === 1 ? 'Можно запустить игру с ИИ-призраком.' : 'Учитель может запускать игру.'}`;
    }
    if (self && Number(self.last_answer_index) === currentIndex && currentIndex >= 0) answeredIndex = currentIndex;
    const arcadeStateDetail = { template, players: players || [], total, currentIndex };
    // Preserve the latest state in case the Three.js module (or its CDN dependency)
    // finishes loading after the first one-second poll has already fired.
    window.__quizspaceArcadeState = arcadeStateDetail;
    window.dispatchEvent(new CustomEvent('quizspace:arcade-state', { detail: arcadeStateDetail }));
  }

  const animalKinds = ['mole', 'fox', 'frog', 'rabbit', 'hedgehog', 'owl'];
  function animalSvg(kind) {
    const art = {
      mole: '<ellipse cx="50" cy="84" rx="30" ry="6" fill="rgba(22,18,40,0.2)"/><ellipse cx="50" cy="52" rx="33" ry="30" fill="#7c5647"/><ellipse cx="50" cy="55" rx="26" ry="23" fill="#926958"/><ellipse cx="50" cy="64" rx="19" ry="13" fill="#e9cfc2"/><ellipse cx="50" cy="59" rx="9" ry="6" fill="#eb8a94"/><ellipse cx="47" cy="57" rx="3" ry="1.8" fill="#ffc4cc"/><circle cx="36" cy="44" r="9.5" fill="none" stroke="#f7c85c" stroke-width="2.6"/><circle cx="64" cy="44" r="9.5" fill="none" stroke="#f7c85c" stroke-width="2.6"/><path d="M45.5 44h9" stroke="#f7c85c" stroke-width="2.6"/><circle cx="36" cy="44" r="4.5" fill="#171b27"/><circle cx="64" cy="44" r="4.5" fill="#171b27"/><circle cx="34.5" cy="42.2" r="1.6" fill="#fff"/><circle cx="62.5" cy="42.2" r="1.6" fill="#fff"/><path d="M44 68q6 5 12 0" fill="none" stroke="#5a362c" stroke-width="2.5" stroke-linecap="round"/><ellipse cx="26" cy="70" rx="8" ry="5" fill="#eab8a8"/><ellipse cx="74" cy="70" rx="8" ry="5" fill="#eab8a8"/>',
      fox: '<ellipse cx="50" cy="84" rx="30" ry="6" fill="rgba(22,18,40,0.2)"/><path d="M18 39 10 9 36 24 50 19 64 24 90 9 82 39 79 67 50 81 21 67Z" fill="#e87b35"/><path d="M20 34 15 15 32 25Z" fill="#2c2432"/><path d="M80 34 85 15 68 25Z" fill="#2c2432"/><path d="M24 56Q50 38 76 56L68 74 50 82 32 74Z" fill="#fff5e6"/><circle cx="37" cy="47" r="5" fill="#1a1e2e"/><circle cx="63" cy="47" r="5" fill="#1a1e2e"/><circle cx="35.3" cy="45" r="1.8" fill="#fff"/><circle cx="61.3" cy="45" r="1.8" fill="#fff"/><ellipse cx="30" cy="56" rx="5.5" ry="3.2" fill="#ff9e9e" opacity=".7"/><ellipse cx="70" cy="56" rx="5.5" ry="3.2" fill="#ff9e9e" opacity=".7"/><ellipse cx="50" cy="61" rx="6" ry="4.5" fill="#212233"/><path d="M44 69q6 4.5 12 0" fill="none" stroke="#5a3529" stroke-width="2.5" stroke-linecap="round"/>',
      frog: '<ellipse cx="50" cy="84" rx="31" ry="6" fill="rgba(22,18,40,0.2)"/><circle cx="30" cy="26" r="15" fill="#63be6d"/><circle cx="70" cy="26" r="15" fill="#63be6d"/><circle cx="50" cy="53" r="34" fill="#6fcf79"/><ellipse cx="50" cy="64" rx="26" ry="18" fill="#b8efb6"/><circle cx="30" cy="26" r="9.5" fill="#fff"/><circle cx="70" cy="26" r="9.5" fill="#fff"/><circle cx="30" cy="26" r="5.2" fill="#18202c"/><circle cx="70" cy="26" r="5.2" fill="#18202c"/><circle cx="28" cy="24" r="2" fill="#fff"/><circle cx="68" cy="24" r="2" fill="#fff"/><ellipse cx="26" cy="52" rx="6" ry="3.5" fill="#ff94a2" opacity=".65"/><ellipse cx="74" cy="52" rx="6" ry="3.5" fill="#ff94a2" opacity=".65"/><path d="M32 57q18 15 36 0" fill="none" stroke="#1e6a46" stroke-width="3.6" stroke-linecap="round"/>',
      rabbit: '<ellipse cx="50" cy="84" rx="29" ry="6" fill="rgba(22,18,40,0.2)"/><ellipse cx="34" cy="21" rx="11" ry="26" transform="rotate(-14 34 21)" fill="#f5ede8" stroke="#cbbcb4" stroke-width="2.5"/><ellipse cx="34" cy="22" rx="5.5" ry="18" transform="rotate(-14 34 22)" fill="#f6b2be"/><ellipse cx="66" cy="21" rx="11" ry="26" transform="rotate(14 66 21)" fill="#f5ede8" stroke="#cbbcb4" stroke-width="2.5"/><ellipse cx="66" cy="22" rx="5.5" ry="18" transform="rotate(14 66 22)" fill="#f6b2be"/><circle cx="50" cy="54" r="30" fill="#f7f0eb"/><ellipse cx="37" cy="48" rx="4.5" ry="5" fill="#1b1f2e"/><ellipse cx="63" cy="48" rx="4.5" ry="5" fill="#1b1f2e"/><circle cx="35.5" cy="46" r="1.7" fill="#fff"/><circle cx="61.5" cy="46" r="1.7" fill="#fff"/><ellipse cx="28" cy="57" rx="5.5" ry="3.2" fill="#f9a3b2" opacity=".7"/><ellipse cx="72" cy="57" rx="5.5" ry="3.2" fill="#f9a3b2" opacity=".7"/><ellipse cx="50" cy="59" rx="6.5" ry="4.5" fill="#ef8094"/><path d="M44 67q6 5 12 0" fill="none" stroke="#8a6c65" stroke-width="2.4" stroke-linecap="round"/>',
      hedgehog: '<ellipse cx="50" cy="84" rx="30" ry="6" fill="rgba(22,18,40,0.2)"/><path d="M14 62 10 41 21 43 19 22 33 32 39 8 50 30 61 8 67 32 81 22 79 43 90 41 86 62 78 74 50 82 22 74Z" fill="#7c573c"/><ellipse cx="50" cy="58" rx="28" ry="22" fill="#edd0ab"/><circle cx="38" cy="51" r="4.5" fill="#1a1f2c"/><circle cx="62" cy="51" r="4.5" fill="#1a1f2c"/><circle cx="36.5" cy="49" r="1.6" fill="#fff"/><circle cx="60.5" cy="49" r="1.6" fill="#fff"/><ellipse cx="30" cy="59" rx="5" ry="3" fill="#f29a9a" opacity=".65"/><ellipse cx="70" cy="59" rx="5" ry="3" fill="#f29a9a" opacity=".65"/><ellipse cx="50" cy="61" rx="6" ry="4.5" fill="#3a2822"/><path d="M44 69q6 4.5 12 0" fill="none" stroke="#7c573c" stroke-width="2.4" stroke-linecap="round"/>',
      owl: '<ellipse cx="50" cy="84" rx="29" ry="6" fill="rgba(22,18,40,0.2)"/><path d="M18 32 14 10 37 21 63 21 86 10 82 32 83 73 50 84 17 73Z" fill="#8b6ab5"/><ellipse cx="50" cy="65" rx="23" ry="16" fill="#d9c6ef"/><circle cx="36" cy="47" r="15.5" fill="#fff5d8" stroke="#6c4d94" stroke-width="2.5"/><circle cx="64" cy="47" r="15.5" fill="#fff5d8" stroke="#6c4d94" stroke-width="2.5"/><circle cx="36" cy="47" r="6.5" fill="#1a1f2d"/><circle cx="64" cy="47" r="6.5" fill="#1a1f2d"/><circle cx="34" cy="44.5" r="2.2" fill="#fff"/><circle cx="62" cy="44.5" r="2.2" fill="#fff"/><path d="M44 59 50 70 56 59Z" fill="#f3a63b"/>'
    };
    return `<svg viewBox="0 0 100 92" aria-hidden="true" focusable="false">${art[kind] || art.mole}</svg>`;
  }

  const normalizeMoleAnswer = value => safe(value).normalize('NFKC').replace(/[\s\u00A0\u202F]+/g, ' ').trim().toLocaleLowerCase();

  function shuffleMole(items) {
    const result = items.slice();
    for (let i = result.length - 1; i > 0; i -= 1) {
      const j = Math.floor(Math.random() * (i + 1));
      [result[i], result[j]] = [result[j], result[i]];
    }
    return result;
  }

  function stopMoleCycle(clearCells = false) {
    if (moleHideTimer) window.clearTimeout(moleHideTimer);
    if (moleWaveTimer) window.clearTimeout(moleWaveTimer);
    moleHideTimer = 0;
    moleWaveTimer = 0;
    moleIsShowing = false;
    moleCycleToken += 1;
    moleWavePlan = [];
    moleWaveCursor = 0;
    moleWaveAnimals = [];
    const board = byId('arcadeMoleBoard');
    (moleCells || []).forEach(cell => {
      cell.disabled = true;
      cell.dataset.answer = '';
      cell.dataset.waveToken = '';
      cell.setAttribute('aria-label', 'Пустая лунка');
      cell.classList.remove('is-visible', 'is-hit', 'is-correct');
      const creature = cell.querySelector('.arcade-mole-creature');
      const label = cell.querySelector('.arcade-mole-answer');
      if (creature) creature.innerHTML = '';
      if (label) label.textContent = '';
    });
    if (clearCells && board) {
      board.replaceChildren();
      moleCells = [];
    }
  }

  function createMultiplayerMoleBoard(question) {
    const board = byId('arcadeMoleBoard');
    if (!board) return;
    stopMoleCycle(true);
    board.hidden = false;
    choices.hidden = true;
    board.setAttribute('aria-label', 'Девять лунок. Животные появляются по одному в случайных лунках; некоторые лунки остаются пустыми.');
    if (byId('arcadeMoleInstruction')) byId('arcadeMoleInstruction').hidden = false;
    board.classList.toggle('arcade-mole-board--few', (question.options || []).length <= 4);
    moleQuestionOptions = (question.options || []).map(answer => safe(answer)).filter(answer => answer.trim() !== '').slice(0, 4);
    moleWaveNumber = 0;
    moleWavePlan = [];
    moleWaveCursor = 0;
    moleWaveAnimals = [];

    for (let i = 0; i < 9; i += 1) {
      const cell = document.createElement('button');
      cell.type = 'button';
      cell.className = 'arcade-mole-cell';
      cell.disabled = true;
      cell.dataset.hole = String(i);
      cell.dataset.answer = '';
      cell.setAttribute('aria-label', 'Пустая лунка');

      const hole = document.createElement('span');
      hole.className = 'arcade-mole-hole';
      hole.setAttribute('aria-hidden', 'true');
      const creature = document.createElement('span');
      creature.className = 'arcade-mole-creature';
      creature.setAttribute('aria-hidden', 'true');
      const label = document.createElement('span');
      label.className = 'arcade-mole-answer';
      cell.append(hole, creature, label);
      cell.addEventListener('click', event => {
        event.preventDefault();
        const answer = cell.dataset.answer || '';
        if (!answer || cell.disabled) return;
        submitAnswer(answer, currentIndex, null, cell, cell.dataset.waveToken || '');
      });
      board.appendChild(cell);
      moleCells.push(cell);
    }
  }

  function makeMoleWavePlan() {
    const answers = moleQuestionOptions.map((answer, originalIndex) => ({ answer, originalIndex }));
    if (!answers.length || !moleCells.length) return [];

    let best = null;
    let bestSameHole = Number.POSITIVE_INFINITY;
    // Randomize both answer order and target holes. Repeated answers are deliberately
    // moved to a different hole whenever a valid arrangement is available.
    for (let attempt = 0; attempt < 36; attempt += 1) {
      const shuffledAnswers = shuffleMole(answers);
      const shuffledHoles = shuffleMole(moleCells.map((_, index) => index)).slice(0, shuffledAnswers.length);
      const candidate = shuffledAnswers.map((item, index) => ({ ...item, holeIndex: shuffledHoles[index] }));
      const sameHole = candidate.reduce((count, item) => {
        return count + (previousMoleAnswerPositions.get(normalizeMoleAnswer(item.answer)) === item.holeIndex ? 1 : 0);
      }, 0);
      if (sameHole < bestSameHole) {
        best = candidate;
        bestSameHole = sameHole;
      }
      if (sameHole === 0) break;
    }

    const plan = best || [];
    previousMoleAnswerPositions = new Map(plan.map(item => [normalizeMoleAnswer(item.answer), item.holeIndex]));
    return plan;
  }

  function showMoleWave(questionIndex) {
    const board = byId('arcadeMoleBoard');
    // Polling runs once per second. This guard prevents a new animal from being
    // spawned by a poll while the current animal is still on the field.
    if (!board || questionIndex !== currentIndex || finished.hidden === false || moleRoundClosed) return;
    if (moleIsShowing || moleHideTimer || moleWaveTimer) return;

    moleIsShowing = true;
    const cycleToken = moleCycleToken;

    // Clear every hole before revealing exactly one animal.
    stopMoleCellsOnly();

    // Once every option has appeared, shuffle the answer sequence and hole positions.
    if (moleWaveCursor >= moleWavePlan.length) {
      moleWaveNumber += 1;
      moleWavePlan = makeMoleWavePlan();
      moleWaveCursor = 0;
      moleWaveAnimals = shuffleMole(animalKinds);
    }

    const displayIndex = moleWaveCursor;
    const item = moleWavePlan[moleWaveCursor];
    moleWaveCursor += 1;
    if (!item) {
      moleIsShowing = false;
      return;
    }

    const cell = moleCells[item.holeIndex];
    if (!cell) {
      moleIsShowing = false;
      moleWaveTimer = window.setTimeout(() => {
        moleWaveTimer = 0;
        if (cycleToken === moleCycleToken) showMoleWave(questionIndex);
      }, 500);
      return;
    }

    const animal = moleWaveAnimals[(moleWaveNumber + displayIndex - 1) % moleWaveAnimals.length] || animalKinds[0];
    const creature = cell.querySelector('.arcade-mole-creature');
    const label = cell.querySelector('.arcade-mole-answer');
    cell.dataset.answer = item.answer;
    cell.dataset.optionIndex = String(item.originalIndex);
    cell.dataset.waveToken = `m${questionIndex}.${cycleToken}.${moleWaveNumber}.${displayIndex}.${Date.now()}`;
    cell.disabled = root.dataset.isPlayer !== '1' || moleRoundClosed || inFlight;
    cell.setAttribute('aria-label', `Животное с вариантом ответа: ${item.answer}`);
    creature.className = `arcade-mole-creature arcade-mole-creature--${animal}`;
    creature.innerHTML = animalSvg(animal);
    label.textContent = item.answer;

    // Explicitly ensure that only the current hole can display an animal/answer.
    moleCells.forEach(otherCell => {
      const isCurrent = otherCell === cell;
      const otherCreature = otherCell.querySelector('.arcade-mole-creature');
      const otherLabel = otherCell.querySelector('.arcade-mole-answer');
      if (!isCurrent) {
        otherCell.classList.remove('is-visible');
        if (otherCreature) otherCreature.innerHTML = '';
        if (otherLabel) otherLabel.textContent = '';
      }
    });

    // Force the transition to restart even when this hole was used in an earlier cycle.
    void cell.offsetWidth;
    cell.classList.add('is-visible');

    // Each animal stays visible for three seconds. The sequence loops until the
    // teacher changes the question or the match ends.
    const dwellMs = 3000;
    const gapMs = 350;
    moleHideTimer = window.setTimeout(() => {
      moleHideTimer = 0;
      if (cycleToken !== moleCycleToken || questionIndex !== currentIndex || finished.hidden === false) {
        moleIsShowing = false;
        return;
      }

      stopMoleCellsOnly();
      moleIsShowing = false;
      moleWaveTimer = window.setTimeout(() => {
        moleWaveTimer = 0;
        if (cycleToken === moleCycleToken) showMoleWave(questionIndex);
      }, gapMs);
    }, dwellMs);
  }

  function advanceMoleAfterHit(questionIndex) {
    if (moleHideTimer) window.clearTimeout(moleHideTimer);
    if (moleWaveTimer) window.clearTimeout(moleWaveTimer);
    moleHideTimer = window.setTimeout(() => {
      moleHideTimer = 0;
      if (questionIndex !== currentIndex || finished.hidden === false) {
        moleIsShowing = false;
        return;
      }
      stopMoleCellsOnly();
      moleIsShowing = false;
      if (moleRoundClosed) return;
      const cycleToken = moleCycleToken;
      moleWaveTimer = window.setTimeout(() => {
        moleWaveTimer = 0;
        if (cycleToken === moleCycleToken) showMoleWave(questionIndex);
      }, 260);
    }, 180);
  }

  function stopMoleCellsOnly() {
    moleCells.forEach(cell => {
      cell.disabled = true;
      cell.dataset.answer = '';
      cell.dataset.waveToken = '';
      cell.setAttribute('aria-label', 'Пустая лунка');
      cell.classList.remove('is-visible', 'is-hit', 'is-correct');
      const creature = cell.querySelector('.arcade-mole-creature');
      const label = cell.querySelector('.arcade-mole-answer');
      if (creature) creature.innerHTML = '';
      if (label) label.textContent = '';
    });
  }

  function lockMoleBoard() {
    // Each appearing mole can be hit once. A successful/failed hit consumes that
    // appearance, then the next animal becomes interactive while the round is open.
    moleCells.forEach(cell => {
      const isVisible = cell.classList.contains('is-visible');
      const alreadyHit = cell.classList.contains('is-hit') || cell.classList.contains('is-correct');
      cell.disabled = !isVisible
        || alreadyHit
        || root.dataset.isPlayer !== '1'
        || moleRoundClosed
        || inFlight;
    });
  }

  function renderQuestion(question, index, questionTotal, remainingMs, selfAnswered, selfLastCorrect, selfLastAnswer, selfEliminated = false, roundClosed = false) {
    if (!question) return;
    total = questionTotal || total;
    const questionCount = byId('arcadeQuestionCount');
    if (questionCount) questionCount.textContent = `${index + 1} / ${total}`;

    if (index !== currentIndex) {
      stopMoleCycle(true);
      currentIndex = index;
      answeredIndex = selfAnswered ? index : -1;
      moleRoundClosed = false;
      prompt.textContent = safe(question.prompt);
      if (question.image_url) { image.src = question.image_url; image.hidden = false; }
      else { image.removeAttribute('src'); image.hidden = true; }
      choices.replaceChildren();

      const moleBoard = byId('arcadeMoleBoard');
      if (template === 'mole') {
        createMultiplayerMoleBoard(question);
      } else {
        if (moleBoard) { moleBoard.hidden = true; stopMoleCycle(true); }
        if (byId('arcadeMoleInstruction')) byId('arcadeMoleInstruction').hidden = true;
        choices.hidden = false;
        (question.options || []).forEach((option, optionIndex) => {
          const answer = safe(option);
          const button = document.createElement('button');
          button.type = 'button'; button.className = 'arcade-choice';
          button.dataset.answer = answer;
          button.textContent = answer;
          button.addEventListener('click', () => submitAnswer(answer, index, optionIndex));
          choices.appendChild(button);
        });
      }
      feedback.textContent = template === 'mole'
        ? 'Поймайте животное с правильным вариантом. Зверьки появляются по одному, по очереди, а часть лунок остаётся пустой.'
        : 'Выберите ответ. Все участники проходят этот вопрос одновременно.';
      feedback.className = 'arcade-duel-feedback';

      if (template === 'mole' && !selfAnswered && root.dataset.isPlayer === '1') {
        showMoleWave(index);
      } else if (template === 'mole' && !selfAnswered) {
        showMoleWave(index);
      }
    }

    currentRemaining = remainingMs;
    remainingAt = performance.now();
    updateTimer();

    if (template === 'mole') {
      moleRoundClosed = !!roundClosed;
      if (moleRoundClosed) {
        lockMoleBoard();
        if (!moleHideTimer && !moleWaveTimer && !moleIsShowing) showMoleWave(index);
        feedback.textContent = '⌛ Время вышло. Раунд закрыт. Ожидаем команду учителя.';
        feedback.className = 'arcade-duel-feedback is-pending';
      } else {
        lockMoleBoard();
        if (!moleHideTimer && !moleWaveTimer && !moleIsShowing && !inFlight) showMoleWave(index);
      }
      return;
    }

    if (selfEliminated) {
      choices.querySelectorAll('button').forEach(button => { button.disabled = true; });
      feedback.textContent = '🐦 Полёт завершён: все три сердца потеряны. Можно наблюдать за другими участниками до конца матча.';
      feedback.className = 'arcade-duel-feedback is-wrong arcade-bird-eliminated-message';
    } else if (selfAnswered || answeredIndex === index) {
      const selectedAnswer = safe(selfLastAnswer);
      choices.querySelectorAll('button').forEach(button => {
        button.disabled = true;
        if (selectedAnswer !== '' && button.dataset.answer === selectedAnswer) button.classList.add(selfLastCorrect === true ? 'is-correct' : 'is-hit');
      });
      feedback.textContent = selectedAnswer === ''
        ? '⌛ Время на ответ завершилось. Переходим к следующему раунду.'
        : (selfLastCorrect === true ? '✓ Ваш ответ верный. Ждём завершения раунда.' : '✕ Ответ неверный. Ваш результат сохранён. Ждём завершения раунда.');
      feedback.className = `arcade-duel-feedback ${selectedAnswer === '' ? 'is-pending' : (selfLastCorrect === true ? 'is-correct' : 'is-wrong')}`;
    }
  }

  function updateTimer() {
    if (live.hidden || finished.hidden === false) return;
    const remaining = Math.max(0, currentRemaining - (performance.now() - remainingAt));
    timer.textContent = String(Math.ceil(remaining / 1000));
    setPercent(timerFill, remaining / 20000 * 100);
  }

  async function submitAnswer(answer, index, optionIndex = null, sourceButton = null, hitToken = '') {
    const repeatableMole = template === 'mole';
    if (inFlight || (!repeatableMole && answeredIndex === index)) return;
    inFlight = true;
    if (repeatableMole) {
      // Only one request is sent for the currently visible animal. After it is
      // checked, this appearance disappears and the next one can be hit.
      moleCells.forEach(button => { button.disabled = true; });
      sourceButton?.classList.add('is-hit');
    } else {
      choices.querySelectorAll('button').forEach(button => { button.disabled = true; });
    }
    feedback.textContent = 'Проверяем ответ…';
    feedback.className = 'arcade-duel-feedback is-pending';
    try {
      const body = new URLSearchParams({ csrf, question_index: String(index), answer });
      if (repeatableMole) body.set('hit_token', hitToken);
      const response = await fetch(answerUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' }, body });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.error || 'Не удалось отправить ответ.');
      if (!repeatableMole) answeredIndex = index;
      const selectedButton = repeatableMole
        ? sourceButton
        : [...choices.querySelectorAll('button')].find(button => button.textContent === answer);
      if (selectedButton) {
        selectedButton.classList.remove('is-hit', 'is-correct');
        selectedButton.classList.add(result.correct ? 'is-correct' : 'is-hit');
      }
      if (repeatableMole) advanceMoleAfterHit(index);
      const answerDetail = { template, answer, optionIndex, correct: !!result.correct, player_slot: myPlayerSlot, points: Number(result.points || 0), correct_count: Number(result.correct_count || 0), wrong_count: Number(result.wrong_count || 0), lives: Number(result.lives ?? 3) };
      if (template === 'bird' && byId('arcadeLivesHearts')) {
        const lives = Math.max(0, Math.min(3, Number(result.lives ?? 3)));
        byId('arcadeLivesHearts').textContent = `${'♥ '.repeat(lives)}${'♡ '.repeat(3 - lives)}`.trim();
        byId('arcadeLivesHud')?.classList.toggle('is-depleted', lives <= 0);
      }
      window.__quizspaceLastArcadeAnswer = answerDetail;
      window.dispatchEvent(new CustomEvent('quizspace:arcade-answer', { detail: answerDetail }));
      feedback.textContent = repeatableMole
        ? (result.correct ? `🎯 Попадание! +1 балл. Верных попаданий: ${result.correct_count}. Продолжайте охоту!` : `Мимо! Ошибка учтена. Верных попаданий: ${result.correct_count}. Следующий зверёк уже скоро.`)
        : (result.correct ? `✓ Правильно! ${result.points} очк. движения за скорость ответа. Ответ сохранён.` : '✕ Неправильно. Ваш ответ сохранён; раунд завершится после ответов остальных.');
      feedback.className = `arcade-duel-feedback ${result.correct ? 'is-correct' : 'is-wrong'}`;
    } catch (error) {
      feedback.textContent = error.message || 'Проблема соединения. Состояние матча будет обновлено автоматически.';
      feedback.className = 'arcade-duel-feedback is-wrong';
      if (repeatableMole) {
        // Failed requests do not consume the current animal; the same animal can
        // be retried while it is still visible, without affecting other game types.
        sourceButton?.classList.remove('is-hit');
        inFlight = false;
        lockMoleBoard();
        await poll();
        return;
      }
      if (answeredIndex !== index) choices.querySelectorAll('button').forEach(button => { button.disabled = false; });
    } finally {
      inFlight = false;
    }
  }

  function renderFinished(data) {
    if (template === 'mole') stopMoleCycle(false);
    live.hidden = true;
    lobby.hidden = true;
    finished.hidden = false;
    const isTug = data.template === 'tug';
    const isMole = data.template === 'mole';
    byId('arcadeFinishEmoji').textContent = isMole ? '🐾' : (data.draw ? '🤝' : (isTug ? '🪢' : '🏆'));
    byId('arcadeFinishTitle').textContent = isMole ? 'Охота завершена!' : (data.draw
      ? (isTug ? 'Командная ничья!' : 'Ничья!')
      : (isTug ? `${safe(data.winner || 'Команда')} победила!` : `${safe(data.winner || 'Победитель')} победил!`));
    let finishText = isMole
      ? 'Игра завершена. Верные ответы, ошибки и пропуски подсчитаны; результаты сохранены в QuizSpace Arcade.'
      : (isTug
        ? 'Результат перетягивания определён по сумме очков всех участников каждой команды.'
        : 'Матч завершён. Результаты сохранены в комнате QuizSpace Arcade; у вошедших в аккаунт учеников они также попадут в аналитику.');
    if (isTug && data.team_scores) finishText += ` Синяя команда: ${safe(data.team_scores.blue)} очк. · Красная команда: ${safe(data.team_scores.red)} очк.`;
    byId('arcadeFinishText').textContent = finishText;
    const scoreBox = byId('arcadeFinishScores');
    scoreBox.replaceChildren();
    (data.players || []).forEach(player => {
      const item = document.createElement('div'); item.className = 'arcade-finish-player';
      const isGhost = !!player.is_ghost;
      const teamName = isTug ? ((isGhost || Number(player.player_slot) % 2 === 0) ? ' · Красная команда' : ' · Синяя команда') : '';
      const name = document.createElement('b'); name.textContent = (player.display_name || player.account_name || 'Игрок') + teamName;
      const score = document.createElement('strong');
      score.textContent = data.template === 'mole'
        ? `${player.correct_count || 0} верных · ${player.error_count ?? player.wrong_count ?? 0} ошибок · ${player.missed_count || 0} пропусков · ${player.progress || 0} очк.`
        : `${player.correct_count} верных · ${player.progress} очк.`;
      item.append(name, score); scoreBox.append(item);
    });
    const resultLink = byId('arcadeMyResult');
    if (data.attempt_url) { resultLink.href = data.attempt_url; resultLink.hidden = false; }
    else resultLink.hidden = true;
  }

  async function poll() {
    if (document.hidden) return;
    try {
      const response = await fetch(stateUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.error || 'Не удалось обновить матч.');
      if (data.status === 'waiting') {
        lobby.hidden = false; live.hidden = true; finished.hidden = true;
        const joined = (data.players || []).length;
        document.getElementById('arcadeLobbyPlayers').textContent = joined === 0
          ? 'Матч создан. Подключите учеников по QR-коду или ссылке выше.'
          : `Подключено игроков: ${joined}. ${joined === 1 ? 'Можно запускать с ИИ-призраком.' : 'Можно запускать игру.'}`;
        renderPlayers(data.players || []);
      } else if (data.status === 'playing') {
        lobby.hidden = true; finished.hidden = true; live.hidden = false;
        total = data.total || total;
        document.getElementById('arcadeRoundStatus').textContent = `Раунд ${data.question_number} из ${data.total}`;
        renderQuestion(data.question, (data.question_number || 1) - 1, data.total, data.remaining_ms, !!data.self_answered, data.self_last_correct, data.self_last_answer, !!data.self_eliminated, !!data.round_closed);
        renderPlayers(data.players || []);
        if (template === 'mole') updateMoleTeacherPanel(data);
        if (!root.dataset.isPlayer || root.dataset.isPlayer !== '1') {
          choices.querySelectorAll('button').forEach(button => { button.disabled = true; });
          byId('arcadeMoleBoard')?.querySelectorAll('button').forEach(button => { button.disabled = true; });
          feedback.textContent = template === 'mole' ? 'Вы наблюдаете за игрой. Животные появляются по одному в случайных лунках; пустые лунки неактивны.' : 'Вы наблюдаете за матчем. Ответы отправляют подключившиеся ученики.';
        }
      } else if (data.status === 'finished') {
        renderPlayers(data.players || []);
        if (template === 'mole') updateMoleTeacherPanel(data);
        if (template === 'rocket' && !finishTransitionStarted) {
          // The server has confirmed completion; only now trigger the rocket launch.
          // Keep the scene visible for the short launch sequence before showing results.
          finishTransitionStarted = true;
          const finishDetail = { template, players: data.players || [] };
          window.__quizspaceArcadeFinished = finishDetail;
          window.dispatchEvent(new CustomEvent('quizspace:arcade-finished', { detail: finishDetail }));
          window.setTimeout(() => renderFinished(data), 2800);
        } else if (template !== 'rocket') {
          renderFinished(data);
        }
      }
      lastRenderedStatus = data.status;
    } catch (error) {
      if (lastRenderedStatus !== 'playing') {
        document.getElementById('arcadeLobbyPlayers').textContent = error.message || 'Переподключаемся…';
      }
    }
  }

  poll();
  pollHandle = window.setInterval(poll, 1000);
  window.setInterval(updateTimer, 100);
  window.addEventListener('beforeunload', () => { if (pollHandle) window.clearInterval(pollHandle); stopMoleCycle(true); });
})();
