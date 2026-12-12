(() => {
  'use strict';
  const root = document.getElementById('arcadeGame');
  const form = document.getElementById('arcadeAnswerForm');
  if (!root || !form) return;

  const template = root.dataset.template || 'race';
  const questions = Array.from(root.querySelectorAll('.arcade-question'));
  const total = questions.length;
  const timeLimit = Math.max(5, Number(root.dataset.timeLimit || 15));
  const nextButton = document.getElementById('arcadeNext');
  const feedback = document.getElementById('arcadeFeedback');
  const payload = document.getElementById('arcadeAnswersPayload');
  const timerLabel = document.getElementById('arcadeTimer');
  const timerFill = document.getElementById('arcadeTimerFill');
  const numberLabel = document.getElementById('arcadeQuestionNumber');
  const correctLabel = document.getElementById('arcadeCorrectCount');
  const fastLabel = document.getElementById('arcadeFastCount');

  let current = 0;
  let answered = false;
  let timerStart = 0;
  let timerHandle = 0;
  let correctCount = 0;
  let fastCount = 0;
  let playerPower = 0;
  let rivalPower = 0;
  let rocketHeight = 0;
  let treasureDistance = 0;
  let towerFloors = 0;
  let moleHits = 0;
  let birdLives = 3;
  let birdStep = 0;
  let lastMoleCorrectHole = -1;
  const savedAnswers = [];

  function normalize(value) {
    return String(value || '')
      .normalize('NFKC')
      .replace(/[\u200B-\u200F\uFEFF\u00AD]/g, '')
      .replace(/[\s\u00A0\u202F]+/g, ' ')
      .trim()
      .toLocaleLowerCase();
  }

  function stopTimer() {
    if (timerHandle) window.clearInterval(timerHandle);
    timerHandle = 0;
  }

  function updateHud() {
    numberLabel.textContent = `${Math.min(current + 1, total)} / ${total}`;
    correctLabel.textContent = String(correctCount);
    fastLabel.textContent = String(fastCount);
  }

  function updateTowerBackdrop() {
    if (template !== 'tower') return;
    const scene = document.querySelector('.arcade-tower-scene--illustrated');
    const svg = scene?.querySelector('svg');
    if (!scene || !svg) return;

    const stage = towerFloors >= 8 ? 'space'
      : towerFloors >= 6 ? 'stratosphere'
      : towerFloors >= 4 ? 'clouds'
      : towerFloors >= 2 ? 'city' : 'construction';
    scene.dataset.towerStage = stage;

    const palettes = {
      construction: ['#a9d8f4', '#e8f1ec', '#798f7a'],
      city: ['#f7bd91', '#f8e0c0', '#8c9a91'],
      clouds: ['#63b8e8', '#d9f2ff', '#7296a0'],
      stratosphere: ['#304a83', '#7184b4', '#455a77'],
      space: ['#090f2d', '#35205d', '#202944']
    };
    const palette = palettes[stage];
    const stops = svg.querySelectorAll('#towerSky stop');
    if (stops[0]) stops[0].setAttribute('stop-color', palette[0]);
    if (stops[1]) stops[1].setAttribute('stop-color', palette[1]);
    const ground = svg.querySelector('#towerGround');
    if (ground) ground.setAttribute('fill', palette[2]);

    const decor = svg.querySelector('#towerDynamicSky');
    if (!decor) return;
    decor.replaceChildren();
    const ns = 'http://www.w3.org/2000/svg';
    const add = (tag, attrs) => {
      const node = document.createElementNS(ns, tag);
      Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, String(value)));
      decor.appendChild(node);
      return node;
    };

    if (stage === 'city') {
      const buildings = [[12,151,54,45],[76,132,62,64],[151,160,48,36],[212,139,70,57],[304,153,58,43],[374,125,78,71],[472,150,55,46],[541,134,62,62],[620,154,52,42],[687,140,58,56]];
      buildings.forEach(([x,y,w,h], i) => {
        add('rect', {x,y,width:w,height:h,rx:3,fill:i%2?'#73899a':'#647f91',opacity:.48});
        for (let wx=x+9; wx<x+w-7; wx+=16) for (let wy=y+10; wy<y+h-5; wy+=17) {
          add('rect',{x:wx,y:wy,width:6,height:7,rx:1,fill:'#fff2c6',opacity:.58});
        }
      });
    }
    if (stage === 'clouds' || stage === 'stratosphere') {
      const cloudY = stage === 'clouds' ? 151 : 174;
      [[88,cloudY,1],[280,cloudY-13,.8],[530,cloudY,1.1],[680,cloudY-18,.72]].forEach(([x,y,k]) => {
        add('ellipse',{cx:x,cy:y,rx:53*k,ry:14*k,fill:'#fff',opacity:stage==='clouds'?.9:.45});
        add('circle',{cx:x-19*k,cy:y-9*k,r:17*k,fill:'#fff',opacity:stage==='clouds'?.92:.48});
        add('circle',{cx:x+8*k,cy:y-13*k,r:22*k,fill:'#fff',opacity:stage==='clouds'?.92:.48});
      });
    }
    if (stage === 'stratosphere' || stage === 'space') {
      for (let i=0;i<58;i++) {
        const x=(i*137+29)%748, y=(i*53+17)%174;
        add('circle',{cx:x,cy:y,r:i%9===0?2.1:1.15,fill:'#fff',opacity:.45+(i%4)*.13});
      }
    }
    if (stage === 'space') {
      add('circle',{cx:608,cy:75,r:35,fill:'#b49aff',opacity:.3});
      add('circle',{cx:600,cy:68,r:29,fill:'#d7c8ff'});
      add('ellipse',{cx:600,cy:69,rx:49,ry:12,fill:'none',stroke:'#f2d8ff','stroke-width':5,opacity:.72,transform:'rotate(-18 600 69)'});
      add('circle',{cx:118,cy:52,r:25,fill:'#eab9a1',opacity:.85});
    }
  }

  function setPercent(element, percent) {
    if (element) element.style.width = `${Math.max(0, Math.min(100, percent))}%`;
  }

  function updateArena(power, isCorrect) {
    const maxPower = Math.max(1, total * 3);
    if (template === 'race') {
      const playerPct = (playerPower / maxPower) * 100;
      const rivalPct = (rivalPower / maxPower) * 100;
      setPercent(document.getElementById('arcadePlayerFill'), playerPct);
      setPercent(document.getElementById('arcadeRivalFill'), rivalPct);
      const playerToken = document.getElementById('arcadePlayerToken');
      const rivalToken = document.getElementById('arcadeRivalToken');
      if (playerToken) playerToken.style.left = `calc(${Math.min(96, playerPct)}% - 15px)`;
      if (rivalToken) rivalToken.style.left = `calc(${Math.min(96, rivalPct)}% - 15px)`;
      const playerText = document.querySelector('.arcade-race-cockpit--player .arcade-race-screen-foot b');
      const rivalText = document.querySelector('.arcade-race-cockpit--rival .arcade-race-screen-foot b');
      if (playerText) playerText.textContent = `${Math.round(playerPct)}%`;
      if (rivalText) rivalText.textContent = `${Math.round(rivalPct)}%`;
      const speedTxt = document.querySelector('.arcade-race-cockpit--player .arcade-race-speed-txt');
      if (speedTxt) speedTxt.textContent = isCorrect ? `${210 + power * 36} KM/H` : '142 KM/H';
      document.querySelectorAll('.arcade-race-cockpit').forEach((screen, index) => {
        screen.style.setProperty('--race-progress', `${index === 0 ? playerPct : rivalPct}%`);
        if (index === 0 && isCorrect) {
          screen.classList.remove('is-boosting');
          void screen.offsetWidth;
          screen.classList.add('is-boosting');
        }
      });
    } else if (template === 'tug') {
      const marker = document.getElementById('arcadeRopeMarker');
      const balance = playerPower - rivalPower;
      const position = Math.max(8, Math.min(92, 50 + balance * (42 / maxPower)));
      if (marker) marker.style.left = `${position}%`;
      const teamsGroup = document.getElementById('arcadeTugTeamsGroup');
      if (teamsGroup) {
        const shiftPx = Math.max(-78, Math.min(78, -balance * (78 / maxPower)));
        teamsGroup.setAttribute('transform', `translate(${shiftPx.toFixed(1)} 0)`);
      }
      const p = document.getElementById('arcadePlayerPower');
      const r = document.getElementById('arcadeRivalPower');
      if (p) p.textContent = String(playerPower);
      if (r) r.textContent = String(rivalPower);
    } else if (template === 'rocket') {
      rocketHeight = Math.max(0, Math.min(100, rocketHeight + (isCorrect ? power * 4.5 : -3)));
      const rocket = document.getElementById('arcadeRocketToken');
      const height = document.getElementById('arcadeRocketHeight');
      const illustration = document.getElementById('arcadeRocketIllustration');
      const altitude = document.getElementById('arcadeRocketAltitude');
      if (rocket) rocket.style.bottom = `${rocketHeight}%`;
      if (height) height.style.height = `${rocketHeight}%`;
      if (illustration) illustration.setAttribute('transform', `translate(0 ${Math.round(-rocketHeight * 0.85)})`);
      if (altitude) altitude.textContent = `Высота: ${Math.round(rocketHeight * 4)} км`;
    } else if (template === 'tower') {
      const stack = document.getElementById('arcadeTowerStack');
      if (isCorrect && stack) {
        // A correct answer always builds exactly one floor; speed bonuses do not
        // multiply the tower height.
        const block = document.createElement('span');
        block.className = 'arcade-tower-block';
        block.dataset.floor = String(towerFloors + 1);
        stack.insertBefore(block, stack.firstChild);
        towerFloors += 1;
      } else if (stack) {
        stack.classList.remove('is-shaking');
        void stack.offsetWidth;
        stack.classList.add('is-shaking');
      }
      const count = document.getElementById('arcadeTowerCount');
      if (count) count.textContent = String(towerFloors);
      updateTowerBackdrop();
    } else if (template === 'mole') {
      if (isCorrect) moleHits += 1;
      const hits = document.getElementById('arcadeMoleHits');
      if (hits) hits.textContent = String(moleHits);
      const showcase = document.querySelector('.arcade-mole-showcase');
      if (showcase) {
        showcase.classList.remove('is-success', 'is-miss');
        void showcase.offsetWidth;
        showcase.classList.add(isCorrect ? 'is-success' : 'is-miss');
      }
    } else if (template === 'bird') {
      const sprite = document.getElementById('arcadeBirdSprite');
      const pipes = document.getElementById('arcadeBirdPipes');
      const hearts = document.getElementById('arcadeLivesHearts');
      const hud = document.getElementById('arcadeLivesHud');
      if (isCorrect) {
        birdStep += 1;
        if (sprite) {
          const y = 116 + Math.sin(birdStep * 1.4) * 26;
          sprite.setAttribute('transform', `translate(135 ${y.toFixed(1)}) rotate(-12)`);
        }
        if (pipes) {
          const shift = -((birdStep * 65) % 240);
          pipes.setAttribute('transform', `translate(${shift} 0)`);
        }
      } else {
        birdLives = Math.max(0, birdLives - 1);
        if (sprite) sprite.setAttribute('transform', 'translate(135 178) rotate(24)');
        if (hearts) hearts.textContent = `${'♥ '.repeat(birdLives)}${'♡ '.repeat(3 - birdLives)}`.trim();
        if (hud) hud.classList.toggle('is-depleted', birdLives <= 0);
      }
    } else {
      treasureDistance = Math.max(0, Math.min(total * 3, treasureDistance + (isCorrect ? power : -1)));
      const percent = (treasureDistance / maxPower) * 100;
      const player = document.getElementById('arcadeMapPlayer');
      const text = document.getElementById('arcadeTreasureText');
      const pathEl = document.getElementById('arcadeSoloTreasurePath');
      if (player && pathEl && typeof pathEl.getTotalLength === 'function') {
        const len = pathEl.getTotalLength();
        const pt = pathEl.getPointAtLength(len * Math.max(0.02, Math.min(0.98, percent / 100)));
        player.style.left = `${(pt.x / 760) * 100}%`;
        player.style.top = `${(pt.y / 255) * 100}%`;
      } else if (player) {
        player.style.left = `${Math.max(4, Math.min(90, percent))}%`;
      }
      if (text) text.textContent = `Карта исследована на ${Math.round(percent)}%`;
      setPercent(document.getElementById('arcadeTreasureFill'), percent);
    }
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

  function buildMoleBoard(question, onAnswer) {
    const board = question.querySelector('[data-mole-board]');
    if (!board) return;
    const choiceButtons = [...question.querySelectorAll('.arcade-choice')];
    board.replaceChildren();
    board.classList.toggle('arcade-mole-board--few', choiceButtons.length <= 4);

    const shuffledChoices = choiceButtons.slice();
    for (let i = shuffledChoices.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [shuffledChoices[i], shuffledChoices[j]] = [shuffledChoices[j], shuffledChoices[i]];
    }

    // Keep the correct answer from appearing in the same hole in two
    // consecutive rounds. This applies to each question, not only page load.
    const correctAnswer = normalize(question.dataset.correct || '');
    let correctHole = shuffledChoices.findIndex(choice => normalize(choice.dataset.answer || '') === correctAnswer);
    if (correctHole >= 0 && shuffledChoices.length > 1 && correctHole === lastMoleCorrectHole) {
      let swapIndex = Math.floor(Math.random() * (shuffledChoices.length - 1));
      if (swapIndex >= correctHole) swapIndex += 1;
      [shuffledChoices[correctHole], shuffledChoices[swapIndex]] = [shuffledChoices[swapIndex], shuffledChoices[correctHole]];
      correctHole = swapIndex;
    }
    if (correctHole >= 0) lastMoleCorrectHole = correctHole;

    shuffledChoices.forEach((choice, index) => {
      const target = document.createElement('button');
      target.type = 'button';
      target.className = 'arcade-mole-target';
      target.dataset.answer = choice.dataset.answer || '';
      target.dataset.holeIndex = String(index);
      const animal = animalKinds[index % animalKinds.length];
      const hole = document.createElement('span'); hole.className = 'arcade-mole-hole';
      const creature = document.createElement('span'); creature.className = `arcade-mole-creature arcade-mole-creature--${animal}`; creature.innerHTML = animalSvg(animal);
      const label = document.createElement('span'); label.className = 'arcade-mole-answer'; label.textContent = choice.dataset.answer || '';
      target.append(label, hole, creature);
      target.addEventListener('click', event => {
        event.preventDefault();
        event.stopPropagation();
        if (!target.disabled) onAnswer(target.dataset.answer || '');
      });
      board.appendChild(target);
    });
  }

  function beginTimer() {
    stopTimer();
    timerStart = performance.now();
    timerLabel.textContent = String(timeLimit);
    setPercent(timerFill, 100);
    timerHandle = window.setInterval(() => {
      const elapsed = (performance.now() - timerStart) / 1000;
      const remaining = Math.max(0, timeLimit - elapsed);
      timerLabel.textContent = String(Math.ceil(remaining));
      setPercent(timerFill, (remaining / timeLimit) * 100);
      if (remaining <= 0) registerAnswer('', true);
    }, 100);
  }

  function registerAnswer(answer, expired) {
    if (answered) return;
    const question = questions[current];
    if (!question) return;
    answered = true;
    stopTimer();

    const elapsed = Math.min(timeLimit, Math.max(0, (performance.now() - timerStart) / 1000));
    const isCorrect = !expired && normalize(answer) === normalize(question.dataset.correct || '');
    const power = elapsed <= 5 ? 3 : (elapsed <= 10 ? 2 : 1);
    const chosenButton = Array.from(question.querySelectorAll('.arcade-choice')).find(button => normalize(button.dataset.answer) === normalize(answer));
    const chosenAnimal = Array.from(question.querySelectorAll('.arcade-mole-target')).find(button => normalize(button.dataset.answer) === normalize(answer));
    if (chosenAnimal) chosenAnimal.classList.add('is-hit');

    if (chosenButton) chosenButton.classList.add('is-selected');
    question.querySelectorAll('.arcade-choice').forEach(button => {
      if (normalize(button.dataset.answer) === normalize(question.dataset.correct || '')) button.classList.add('is-correct');
      button.disabled = true;
    });
    question.querySelectorAll('.arcade-mole-target').forEach(button => {
      if (normalize(button.dataset.answer) === normalize(question.dataset.correct || '')) button.classList.add('is-correct');
      button.disabled = true;
    });

    if (isCorrect) {
      correctCount += 1;
      if (elapsed <= 5) fastCount += 1;
      playerPower += power;
      feedback.textContent = `✅ Верно! ${elapsed <= 5 ? 'Молниеносный ответ — максимальный рывок!' : elapsed <= 10 ? 'Хорошая скорость — сильный ход!' : 'Верно — вы продвинулись вперёд.'}`;
      feedback.className = 'arcade-feedback is-correct';
    } else {
      rivalPower += 1;
      feedback.textContent = expired
        ? `⏱️ Время вышло. Правильный ответ: ${question.dataset.correct || '—'}. Соперник сделал ход.`
        : `❌ Не совсем. Правильный ответ: ${question.dataset.correct || '—'}. Соперник перетянул на себя ход.`;
      feedback.className = 'arcade-feedback is-wrong';
    }

    savedAnswers.push({ id: Number(question.dataset.id), answer: String(answer || '') });
    updateArena(power, isCorrect);
    updateHud();
    nextButton.disabled = false;
    nextButton.textContent = current === total - 1 ? 'Завершить и сохранить результат' : 'Следующий вопрос →';
  }

  function showQuestion(index) {
    current = index;
    answered = false;
    questions.forEach((question, i) => { question.hidden = i !== index; });
    if (template === 'mole' && questions[index]) {
      buildMoleBoard(questions[index], answer => registerAnswer(answer, false));
    }
    feedback.textContent = 'Выберите ответ, чтобы сделать ход.';
    feedback.className = 'arcade-feedback';
    nextButton.disabled = true;
    nextButton.textContent = index === total - 1 ? 'Завершить и сохранить результат' : 'Следующий вопрос →';
    updateHud();
    beginTimer();
  }

  questions.forEach(question => {
    if (template !== 'mole') {
      question.querySelectorAll('.arcade-choice').forEach(button => {
        button.addEventListener('click', () => registerAnswer(button.dataset.answer || '', false));
      });
    }
  });

  nextButton.addEventListener('click', () => {
    if (!answered) return;
    if (current < total - 1) {
      showQuestion(current + 1);
      return;
    }
    stopTimer();
    payload.value = JSON.stringify(savedAnswers);
    nextButton.disabled = true;
    nextButton.textContent = 'Сохраняем результат…';
    form.submit();
  });

  if (template === 'tower') updateTowerBackdrop();
  if (total > 0) showQuestion(0);
})();
