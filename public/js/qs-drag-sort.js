(() => {
  'use strict';

  const DEFAULT_SETTINGS = {
    allow_move: true,
    allow_reorder: true,
    allow_swap: true,
    allow_cross_zone: true,
    allow_return: true,
    restrict_area: true,
    shuffle_on_start: true,
    shuffle_renumber: false
  };

  function parseSettings(root, explicitSettings) {
    let parsed = {};
    if (root && root.dataset && root.dataset.interactionSettings) {
      try {
        const raw = JSON.parse(root.dataset.interactionSettings);
        if (raw && typeof raw === 'object') parsed = raw;
      } catch (_) {}
    }
    const merged = Object.assign({}, DEFAULT_SETTINGS, parsed, explicitSettings || {});
    Object.keys(DEFAULT_SETTINGS).forEach(k => {
      merged[k] = Boolean(merged[k]);
    });
    return merged;
  }

  function swapNodes(a, b) {
    if (!a || !b || a === b || !a.parentNode || !b.parentNode) return false;
    const aParent = a.parentNode;
    const aNext = a.nextSibling;
    const bParent = b.parentNode;
    const bNext = b.nextSibling;
    if (aNext === b) {
      aParent.insertBefore(b, a);
    } else if (bNext === a) {
      bParent.insertBefore(a, b);
    } else {
      const marker = document.createComment('qs-swap');
      aParent.insertBefore(marker, a);
      bParent.insertBefore(a, bNext);
      aParent.insertBefore(b, marker);
      marker.remove();
    }
    return true;
  }

  function flashInvalid(node) {
    if (!node || !node.classList) return;
    node.classList.remove('qs-dnd-invalid');
    void node.offsetWidth;
    node.classList.add('qs-dnd-invalid');
    window.setTimeout(() => node.classList.remove('qs-dnd-invalid'), 380);
  }

  function canMoveBetween(fromZone, toZone, zones, settings) {
    if (!settings.allow_move) return false;
    if (!toZone) return false;
    if (fromZone === toZone) return settings.allow_reorder;
    if (!settings.allow_cross_zone) return false;
    const bankZone = zones[0] || null;
    if (toZone === bankZone && fromZone !== bankZone && !settings.allow_return) return false;
    return true;
  }

  function createControlBar(root, callbacks) {
    const bar = document.createElement('div');
    bar.className = 'qs-model-controls';
    bar.setAttribute('role', 'toolbar');
    bar.setAttribute('aria-label', 'Керування вибраним елементом');
    bar.hidden = true;
    bar.innerHTML = [
      '<span class="qs-model-controls-label"></span>',
      '<button type="button" class="qs-ctrl-btn" data-qs-act="left" title="Ліворуч (←)" aria-label="Перемістити ліворуч">←</button>',
      '<button type="button" class="qs-ctrl-btn" data-qs-act="right" title="Праворуч (→)" aria-label="Перемістити праворуч">→</button>',
      '<button type="button" class="qs-ctrl-btn" data-qs-act="swap" title="Обміняти місцями з іншим" aria-label="Обміняти місцями">⇄</button>',
      '<button type="button" class="qs-ctrl-btn" data-qs-act="return" title="Повернути у банк" aria-label="Повернути на вихідну позицію">↩</button>',
      '<button type="button" class="qs-ctrl-btn qs-ctrl-close" data-qs-act="clear" title="Зняти виділення" aria-label="Зняти виділення">✕</button>'
    ].join('');
    bar.addEventListener('click', event => {
      const btn = event.target.closest('[data-qs-act]');
      if (!btn) return;
      event.preventDefault();
      event.stopPropagation();
      callbacks.onAction(btn.dataset.qsAct);
    });
    root.appendChild(bar);
    return bar;
  }

  /*
   * Pointer-based drag & flexible interaction between answer/bank zones.
   * Supports:
   *  - Mouse & Touch Drag & Drop (Pointer Events, ghost, placeholder, FLIP)
   *  - Select object -> Select destination zone or Swap with another object
   *  - Arrow keys & compact touch toolbar (← → ⇄ ↩)
   *  - Configurable interaction_settings
   */
  function mountPointer({
    root,
    zoneSelector,
    tileSelector,
    onChange = null,
    disabled = null,
    threshold = 4,
    duration = 220,
    settings: explicitSettings = null,
    tapMode = 'toggle',
    showControls = true
  } = {}) {
    if (typeof root === 'string') root = document.querySelector(root);
    if (!root || !zoneSelector || !tileSelector) return { destroy() {} };

    const settings = parseSettings(root, explicitSettings);
    let drag = null;
    let suppressedTile = null;
    let suppressUntil = 0;
    let destroyed = false;
    let moveFrame = 0;
    let pickedTile = null;
    let swapPending = false;

    const zones = () => [...root.querySelectorAll(zoneSelector)];
    const tileOf = node => node?.closest?.(tileSelector) || null;
    const zoneOf = node => node?.closest?.(zoneSelector) || null;
    const isPlaceholder = node => !!node?.classList?.contains('qs-pointer-placeholder');
    const flowItems = zone => [...(zone?.children || [])].filter(node => node.matches?.(tileSelector) || isPlaceholder(node));
    const inside = (node, x, y) => {
      if (!node) return false;
      const rect = node.getBoundingClientRect();
      return x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom;
    };
    const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
    const isDisabledTile = (tile, event = null) => {
      if (!tile || !root.contains(tile)) return true;
      if (tile.matches(':disabled,[aria-disabled="true"]')) return true;
      if (typeof disabled === 'function' && disabled(tile, event)) return true;
      return false;
    };

    function captureRects() {
      const found = [...root.querySelectorAll(tileSelector), ...root.querySelectorAll('.qs-pointer-placeholder')];
      return new Map(found.map(node => [node, node.getBoundingClientRect()]));
    }

    function animateLayout(before, overrides = new Map()) {
      if (!before || prefersReducedMotion()) return;
      const ms = Math.max(1, Number(duration) || 220);
      const nodes = new Set([...(before?.keys?.() || []), ...(overrides?.keys?.() || [])]);
      for (const node of nodes) {
        if (!node?.isConnected) continue;
        const oldRect = before.get(node) || overrides.get(node);
        if (!oldRect) continue;
        const newRect = node.getBoundingClientRect();
        const origin = overrides.get(node) || oldRect;
        const dx = origin.left - newRect.left;
        const dy = origin.top - newRect.top;
        if (Math.abs(dx) < 1 && Math.abs(dy) < 1) continue;
        try {
          node.animate(
            [{ transform: `translate3d(${dx}px, ${dy}px, 0)` }, { transform: 'translate3d(0, 0, 0)' }],
            { duration: ms, easing: 'cubic-bezier(.2,.75,.25,1)' }
          );
        } catch (_) {
          node.style.transform = `translate3d(${dx}px, ${dy}px, 0)`;
          requestAnimationFrame(() => {
            node.style.transition = `transform ${ms}ms cubic-bezier(.2,.75,.25,1)`;
            node.style.transform = 'translate3d(0,0,0)';
            window.setTimeout(() => { node.style.transition = ''; node.style.transform = ''; }, ms + 40);
          });
        }
      }
    }

    function notifyChange(tile, from, destination, point) {
      try { onChange?.({ tile, from, destination, point }); }
      catch (error) { console.error('QS pointer drag onChange failed', error); }
    }

    let controlBar = null;
    function syncControlBar() {
      if (!controlBar) return;
      if (!pickedTile || !pickedTile.isConnected || !settings.allow_move || isDisabledTile(pickedTile)) {
        controlBar.hidden = true;
        zones().forEach(z => z.classList.remove('qs-dnd-available'));
        return;
      }
      const currentZone = zoneOf(pickedTile);
      const allZones = zones();
      const bankZone = allZones[0] || null;
      const inBank = currentZone === bankZone;
      const label = controlBar.querySelector('.qs-model-controls-label');
      if (label) {
        const txt = (pickedTile.textContent || '').trim();
        label.textContent = swapPending ? `Оберіть елемент для обміну з «${txt}»` : `Обрано: «${txt}»`;
      }
      const leftBtn = controlBar.querySelector('[data-qs-act="left"]');
      const rightBtn = controlBar.querySelector('[data-qs-act="right"]');
      const swapBtn = controlBar.querySelector('[data-qs-act="swap"]');
      const retBtn = controlBar.querySelector('[data-qs-act="return"]');
      if (leftBtn) leftBtn.hidden = !settings.allow_reorder;
      if (rightBtn) rightBtn.hidden = !settings.allow_reorder;
      if (swapBtn) {
        swapBtn.hidden = !settings.allow_swap;
        swapBtn.classList.toggle('is-active', swapPending);
      }
      if (retBtn) retBtn.hidden = !settings.allow_return || inBank;
      controlBar.hidden = false;

      allZones.forEach(z => {
        const allowed = canMoveBetween(currentZone, z, allZones, settings);
        z.classList.toggle('qs-dnd-available', allowed && z !== currentZone);
      });
    }

    function clearPick() {
      if (pickedTile) {
        pickedTile.classList.remove('is-picked', 'is-swap-source');
        pickedTile.removeAttribute('aria-selected');
      }
      pickedTile = null;
      swapPending = false;
      syncControlBar();
    }

    function pickTile(tile, enableSwap = false) {
      if (!settings.allow_move || isDisabledTile(tile)) return;
      if (pickedTile && pickedTile !== tile) {
        pickedTile.classList.remove('is-picked', 'is-swap-source');
        pickedTile.removeAttribute('aria-selected');
      }
      pickedTile = tile;
      swapPending = Boolean(enableSwap && settings.allow_swap);
      pickedTile.classList.add('is-picked');
      pickedTile.classList.toggle('is-swap-source', swapPending);
      pickedTile.setAttribute('aria-selected', 'true');
      syncControlBar();
    }

    function performSwap(tileA, tileB) {
      if (!settings.allow_swap || !tileA || !tileB || tileA === tileB) return false;
      if (isDisabledTile(tileA) || isDisabledTile(tileB)) return false;
      const zoneA = zoneOf(tileA);
      const zoneB = zoneOf(tileB);
      if (!zoneA || !zoneB) return false;
      if (zoneA !== zoneB && !settings.allow_cross_zone) {
        flashInvalid(tileB);
        return false;
      }
      const before = captureRects();
      swapNodes(tileA, tileB);
      animateLayout(before);
      clearPick();
      notifyChange(tileA, zoneA, zoneB, null);
      return true;
    }

    function shiftTile(tile, direction) {
      if (!tile || !settings.allow_move || isDisabledTile(tile)) return false;
      const zone = zoneOf(tile);
      if (!zone) return false;
      const items = [...zone.querySelectorAll(`:scope > ${tileSelector}`)];
      const idx = items.indexOf(tile);
      if (idx < 0) return false;
      const allZones = zones();
      const before = captureRects();
      if (direction === -1 && settings.allow_reorder && idx > 0) {
        zone.insertBefore(tile, items[idx - 1]);
        animateLayout(before);
        notifyChange(tile, zone, zone, null);
        return true;
      }
      if (direction === 1 && settings.allow_reorder && idx < items.length - 1) {
        zone.insertBefore(tile, items[idx + 1].nextSibling);
        animateLayout(before);
        notifyChange(tile, zone, zone, null);
        return true;
      }
      const zIdx = allZones.indexOf(zone);
      const nextZone = direction > 0 ? allZones[zIdx + 1] || allZones[0] : allZones[zIdx - 1] || allZones[allZones.length - 1];
      if (nextZone && nextZone !== zone && canMoveBetween(zone, nextZone, allZones, settings)) {
        nextZone.appendChild(tile);
        animateLayout(before);
        syncControlBar();
        notifyChange(tile, zone, nextZone, null);
        return true;
      }
      flashInvalid(tile);
      return false;
    }

    if (showControls && settings.allow_move) {
      controlBar = createControlBar(root, {
        onAction(act) {
          if (!pickedTile) return;
          const currentZone = zoneOf(pickedTile);
          const allZones = zones();
          if (act === 'left') shiftTile(pickedTile, -1);
          else if (act === 'right') shiftTile(pickedTile, 1);
          else if (act === 'swap') {
            if (!settings.allow_swap) return;
            swapPending = !swapPending;
            pickedTile.classList.toggle('is-swap-source', swapPending);
            syncControlBar();
          } else if (act === 'return') {
            const bankZone = allZones[0];
            if (bankZone && currentZone !== bankZone && canMoveBetween(currentZone, bankZone, allZones, settings)) {
              const before = captureRects();
              bankZone.appendChild(pickedTile);
              animateLayout(before);
              clearPick();
              notifyChange(pickedTile, currentZone, bankZone, null);
            }
          } else if (act === 'clear') {
            clearPick();
          }
        }
      });
    }

    function makePlaceholder(rect) {
      const node = document.createElement('span');
      node.className = 'qs-pointer-placeholder';
      node.setAttribute('aria-hidden', 'true');
      Object.assign(node.style, {
        display: 'inline-block',
        width: `${rect.width}px`,
        height: `${rect.height}px`,
        minWidth: `${rect.width}px`,
        minHeight: `${rect.height}px`,
        flex: `0 0 ${rect.width}px`,
        boxSizing: 'border-box'
      });
      return node;
    }

    function makeGhost(tile, rect, x, y, offsetX, offsetY) {
      const ghost = tile.cloneNode(true);
      ghost.classList.add('qs-pointer-drag-ghost');
      try {
        const computed = getComputedStyle(tile);
        for (let i = 0; i < computed.length; i++) {
          const property = computed[i];
          if (property && !['position','left','top','z-index','transform','transition','pointer-events','margin'].includes(property)) {
            ghost.style.setProperty(property, computed.getPropertyValue(property));
          }
        }
      } catch (_) {}
      Object.assign(ghost.style, {
        position: 'fixed', left: '0', top: '0', zIndex: '2147483646',
        pointerEvents: 'none', width: `${rect.width}px`, height: `${rect.height}px`,
        margin: '0', boxSizing: 'border-box', transform: `translate3d(${x - offsetX}px,${y - offsetY}px,0)`,
        opacity: '1', cursor: 'grabbing', transition: 'none',
        boxShadow: '0 18px 38px rgba(0,0,0,.26)',
        filter: 'saturate(1.08)'
      });
      document.body.appendChild(ghost);
      return ghost;
    }

    function insertionReference(destination, x, y, hit) {
      const hitTile = tileOf(hit);
      if (hitTile && hitTile !== drag?.tile && hitTile.parentElement === destination) {
        const rect = hitTile.getBoundingClientRect();
        const sameRow = Math.abs(y - (rect.top + rect.height / 2)) <= Math.max(8, rect.height * .34);
        const after = sameRow ? x > rect.left + rect.width / 2 : y > rect.top + rect.height / 2;
        return after ? hitTile.nextSibling : hitTile;
      }
      if (isPlaceholder(hit) && hit.parentElement === destination) return hit;

      const items = flowItems(destination).filter(node => node !== drag?.placeholder);
      for (const item of items) {
        const rect = item.getBoundingClientRect();
        const midY = rect.top + rect.height / 2;
        const sameRow = Math.abs(y - midY) <= Math.max(8, rect.height * .32);
        if (y < midY - rect.height * .18 || (sameRow && x < rect.left + rect.width / 2)) return item;
      }
      return null;
    }

    function previewDropAt(x, y) {
      if (!drag) return;
      const allZones = zones();
      const hit = document.elementFromPoint(x, y);
      const rawDest = zoneOf(hit) || allZones.find(zone => inside(zone, x, y));
      const destination = rawDest && canMoveBetween(drag.source, rawDest, allZones, settings) ? rawDest : null;
      allZones.forEach(zone => zone.classList.toggle('qs-pointer-drop-target', zone === destination));
      if (!destination || !drag.placeholder) return;
      const reference = insertionReference(destination, x, y, hit);
      if (drag.placeholder.parentElement === destination && reference === drag.placeholder) return;
      if (drag.source === destination && !settings.allow_reorder) return;

      const before = captureRects();
      destination.insertBefore(drag.placeholder, reference || null);
      animateLayout(before);
    }

    function updateDragPosition(x, y) {
      if (!drag) return;
      drag.lastX = x;
      drag.lastY = y;
      drag.ghost.style.transform = `translate3d(${x - drag.offsetX}px,${y - drag.offsetY}px,0)`;
      previewDropAt(x, y);
    }

    function restoreOrCommit(dropPoint = null) {
      if (!drag) return;
      const current = drag;
      if (moveFrame) { cancelAnimationFrame(moveFrame); moveFrame = 0; }
      if (dropPoint && current.moved) updateDragPosition(dropPoint.x, dropPoint.y);

      const allZones = zones();
      let droppedOutOfArea = false;
      if (dropPoint && current.moved && settings.restrict_area) {
        const hit = document.elementFromPoint(dropPoint.x, dropPoint.y);
        const dest = zoneOf(hit) || allZones.find(z => inside(z, dropPoint.x, dropPoint.y));
        if (!dest || !canMoveBetween(current.source, dest, allZones, settings)) {
          droppedOutOfArea = true;
        }
      }

      const destination = (!droppedOutOfArea && current.placeholder?.parentElement) ? current.placeholder.parentElement : current.source;
      const before = captureRects();
      const ghostRect = current.ghost?.getBoundingClientRect?.() || current.startRect;
      const overrides = new Map([[current.tile, ghostRect]]);

      if (droppedOutOfArea) {
        current.placeholder?.remove();
        if (current.source?.isConnected) {
          const siblings = [...current.source.children];
          const ref = siblings[current.sourceIndex] || null;
          current.source.insertBefore(current.tile, ref);
        }
        flashInvalid(current.tile);
      } else if (current.placeholder?.parentNode) {
        current.placeholder.parentNode.insertBefore(current.tile, current.placeholder);
        current.placeholder.remove();
      } else if (current.source?.isConnected) {
        current.source.appendChild(current.tile);
      }

      current.ghost?.remove();
      allZones.forEach(zone => zone.classList.remove('qs-pointer-drop-target', 'is-drop-target'));
      current.tile.classList.remove('qs-pointer-dragging', 'dragging', 'is-dragging');
      current.tile.removeAttribute('aria-grabbed');
      current.tile.style.touchAction = 'none';
      current.tile.style.userSelect = 'none';
      current.tile.style.webkitUserSelect = 'none';

      const finalDestination = current.tile.parentElement || destination;
      animateLayout(before, overrides);
      drag = null;
      if (current.moved) {
        suppressedTile = current.tile;
        suppressUntil = Date.now() + 650;
        if (!droppedOutOfArea) {
          notifyChange(current.tile, current.source, finalDestination, dropPoint || { x: current.lastX, y: current.lastY });
        }
      }
      syncControlBar();
    }

    const onPointerDown = event => {
      if (!settings.allow_move) return;
      const tile = tileOf(event.target);
      if (!tile || isDisabledTile(tile, event)) return;
      if (drag || event.isPrimary === false || (event.pointerType === 'mouse' && event.button !== 0)) return;
      const source = zoneOf(tile);
      if (!source) return;
      const rect = tile.getBoundingClientRect();
      const sourceIndex = [...source.children].indexOf(tile);
      drag = {
        tile, source, sourceIndex, pointerId: event.pointerId,
        startX: event.clientX, startY: event.clientY,
        offsetX: event.clientX - rect.left, offsetY: event.clientY - rect.top,
        startRect: rect, moved: false, placeholder: null, ghost: null,
        lastX: event.clientX, lastY: event.clientY
      };
      try { root.setPointerCapture?.(event.pointerId); } catch (_) {}
    };
    const releaseRootCapture = pointerId => {
      try { if (root.hasPointerCapture?.(pointerId)) root.releasePointerCapture(pointerId); } catch (_) {}
    };

    const onPointerMove = event => {
      if (!drag || drag.pointerId !== event.pointerId) return;
      const dx = event.clientX - drag.startX;
      const dy = event.clientY - drag.startY;
      if (!drag.moved && Math.hypot(dx, dy) < threshold) return;
      if (event.cancelable) event.preventDefault();

      if (!drag.moved) {
        clearPick();
        drag.moved = true;
        const rect = drag.tile.getBoundingClientRect();
        const before = captureRects();
        drag.placeholder = makePlaceholder(rect);
        drag.tile.parentNode.insertBefore(drag.placeholder, drag.tile);
        drag.ghost = makeGhost(drag.tile, rect, event.clientX, event.clientY, drag.offsetX, drag.offsetY);
        drag.tile.remove();
        animateLayout(before);
      }

      drag.lastX = event.clientX;
      drag.lastY = event.clientY;
      if (!moveFrame) {
        moveFrame = requestAnimationFrame(() => {
          moveFrame = 0;
          if (drag) updateDragPosition(drag.lastX, drag.lastY);
        });
      }
    };

    const onPointerUp = event => {
      if (!drag || drag.pointerId !== event.pointerId) return;
      const pointerId = drag.pointerId;
      if (drag.moved) restoreOrCommit({ x: event.clientX, y: event.clientY });
      else drag = null;
      releaseRootCapture(pointerId);
    };
    const onPointerCancel = event => {
      if (drag && drag.pointerId === event.pointerId) {
        const pointerId = drag.pointerId; restoreOrCommit(null); releaseRootCapture(pointerId);
      }
    };
    const onWindowBlur = () => {
      if (drag) { const pointerId = drag.pointerId; restoreOrCommit(null); releaseRootCapture(pointerId); }
    };

    function moveByClick(tile, event = null) {
      if (!settings.allow_move || isDisabledTile(tile, event)) return;
      if (pickedTile && swapPending && pickedTile !== tile) {
        performSwap(pickedTile, tile);
        return;
      }
      if (event && event.shiftKey && settings.allow_swap) {
        if (pickedTile && pickedTile !== tile) { performSwap(pickedTile, tile); return; }
        pickTile(tile, true);
        return;
      }
      if (tapMode === 'select') {
        if (pickedTile === tile) { clearPick(); return; }
        if (pickedTile && settings.allow_swap) { performSwap(pickedTile, tile); return; }
        pickTile(tile, false);
        return;
      }
      // Default 'toggle' mode: 1-tap moves between bank and answer, while keeping selection/swap accessible
      const source = zoneOf(tile);
      const available = zones();
      const destination = source === available[0] ? available[1] : available[0];
      if (!source || !destination || !canMoveBetween(source, destination, available, settings)) {
        pickTile(tile, false);
        return;
      }
      const before = captureRects();
      destination.appendChild(tile);
      animateLayout(before);
      pickTile(tile, false);
      suppressedTile = tile;
      suppressUntil = Date.now() + 250;
      notifyChange(tile, source, destination, null);
    }

    const onClickCapture = event => {
      if (event.target.closest?.('.qs-model-controls')) return;
      const tile = tileOf(event.target);
      if (tile && root.contains(tile)) {
        if (suppressedTile === tile && Date.now() < suppressUntil) {
          event.preventDefault(); event.stopPropagation(); event.stopImmediatePropagation?.();
          suppressedTile = null;
          return;
        }
        event.preventDefault(); event.stopPropagation(); event.stopImmediatePropagation?.();
        moveByClick(tile, event);
        return;
      }
      // Clicking an empty destination zone while a tile is picked moves it there
      const destZone = zoneOf(event.target);
      if (destZone && pickedTile && root.contains(destZone)) {
        const srcZone = zoneOf(pickedTile);
        const allZones = zones();
        if (srcZone && destZone !== srcZone && canMoveBetween(srcZone, destZone, allZones, settings)) {
          const before = captureRects();
          const moved = pickedTile;
          destZone.appendChild(moved);
          animateLayout(before);
          clearPick();
          notifyChange(moved, srcZone, destZone, null);
        }
      }
    };

    const onKeyDown = event => {
      const tile = tileOf(event.target);
      if (!tile || !root.contains(tile)) return;
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        moveByClick(tile, event);
      } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        shiftTile(tile, -1);
        tile.focus?.();
      } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        shiftTile(tile, 1);
        tile.focus?.();
      } else if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
        event.preventDefault();
        const srcZone = zoneOf(tile);
        const allZones = zones();
        const destZone = srcZone === allZones[0] ? allZones[1] : allZones[0];
        if (destZone && canMoveBetween(srcZone, destZone, allZones, settings)) {
          const before = captureRects();
          destZone.appendChild(tile);
          animateLayout(before);
          notifyChange(tile, srcZone, destZone, null);
          tile.focus?.();
        }
      } else if (event.key === 'Escape') {
        clearPick();
      }
    };

    root.querySelectorAll(tileSelector).forEach(tile => {
      tile.draggable = false;
      tile.style.touchAction = settings.allow_move ? 'none' : 'auto';
      tile.style.userSelect = 'none';
      tile.style.webkitUserSelect = 'none';
      if (!tile.hasAttribute('tabindex')) tile.tabIndex = 0;
      tile.addEventListener('dragstart', event => event.preventDefault());
    });

    root.addEventListener('pointerdown', onPointerDown, true);
    root.addEventListener('click', onClickCapture, true);
    root.addEventListener('keydown', onKeyDown, true);
    document.addEventListener('pointermove', onPointerMove, { capture: true, passive: false });
    document.addEventListener('pointerup', onPointerUp, true);
    document.addEventListener('pointercancel', onPointerCancel, true);
    window.addEventListener('blur', onWindowBlur);

    return {
      settings,
      clearSelection: clearPick,
      destroy() {
        if (destroyed) return;
        destroyed = true;
        if (moveFrame) { cancelAnimationFrame(moveFrame); moveFrame = 0; }
        if (drag) restoreOrCommit(null);
        clearPick();
        controlBar?.remove();
        root.removeEventListener('pointerdown', onPointerDown, true);
        root.removeEventListener('click', onClickCapture, true);
        root.removeEventListener('keydown', onKeyDown, true);
        document.removeEventListener('pointermove', onPointerMove, true);
        document.removeEventListener('pointerup', onPointerUp, true);
        document.removeEventListener('pointercancel', onPointerCancel, true);
        window.removeEventListener('blur', onWindowBlur);
      }
    };
  }

  /*
   * Slot-based placement for Fill-in-the-blank (1 or multiple gaps) & containers.
   * Supports:
   *  - Dragging tiles from bank into any slot, between slots (swap!), or back to bank
   *  - Replacing an already-occupied slot (returns previous tile to bank)
   *  - Click tile -> places into active/first empty slot; click slot -> selects or returns
   *  - Touch & mouse via Pointer Events, plus keyboard navigation
   */
  function mountSlots({
    root,
    bankSelector,
    slotSelector,
    tileSelector,
    onChange = null,
    disabled = null,
    settings: explicitSettings = null
  } = {}) {
    if (typeof root === 'string') root = document.querySelector(root);
    if (!root || !bankSelector || !slotSelector || !tileSelector) return { destroy() {} };

    const settings = parseSettings(root, explicitSettings);
    let drag = null;
    let selectedTile = null;
    let activeSlot = null;
    let suppressedUntil = 0;
    let destroyed = false;

    const bank = () => root.querySelector(bankSelector);
    const slots = () => [...root.querySelectorAll(slotSelector)];
    const tileInSlot = slot => slot?.querySelector?.(tileSelector) || null;
    const isDisabled = () => (typeof disabled === 'function' && disabled());

    function setActiveSlot(slot) {
      slots().forEach(s => s.classList.toggle('is-active-slot', s === slot));
      activeSlot = slot || null;
    }

    function clearSelectedTile() {
      if (selectedTile) selectedTile.classList.remove('is-picked', 'is-selected');
      selectedTile = null;
      slots().forEach(s => s.classList.remove('qs-dnd-available'));
    }

    function selectTile(tile) {
      if (!settings.allow_move || isDisabled()) return;
      if (selectedTile === tile) {
        clearSelectedTile();
        return;
      }
      clearSelectedTile();
      selectedTile = tile;
      tile.classList.add('is-picked', 'is-selected');
      slots().forEach(s => s.classList.add('qs-dnd-available'));
    }

    function syncSlotPlaceholder(slot) {
      if (!slot) return;
      const tile = tileInSlot(slot);
      slot.dataset.empty = tile ? '0' : '1';
      slot.classList.toggle('is-filled', Boolean(tile));
      const placeholder = slot.querySelector('.qs-slot-placeholder');
      if (placeholder) placeholder.hidden = Boolean(tile);
    }

    function placeInSlot(tile, targetSlot) {
      if (!tile || !targetSlot || !settings.allow_move || isDisabled()) return false;
      const bankEl = bank();
      const sourceSlot = tile.closest(slotSelector);
      const existing = tileInSlot(targetSlot);

      if (sourceSlot === targetSlot) return false;
      if (sourceSlot && !settings.allow_cross_zone) {
        flashInvalid(targetSlot);
        return false;
      }

      if (existing && existing !== tile) {
        if (sourceSlot && settings.allow_swap) {
          sourceSlot.appendChild(existing);
          syncSlotPlaceholder(sourceSlot);
        } else if (settings.allow_return && bankEl) {
          bankEl.appendChild(existing);
        } else {
          flashInvalid(targetSlot);
          return false;
        }
      }

      targetSlot.appendChild(tile);
      syncSlotPlaceholder(sourceSlot);
      syncSlotPlaceholder(targetSlot);
      clearSelectedTile();
      setActiveSlot(null);
      try { onChange?.(slots()); } catch (_) {}
      return true;
    }

    function returnToBank(tile) {
      const bankEl = bank();
      if (!tile || !bankEl || !settings.allow_return || isDisabled()) return false;
      const sourceSlot = tile.closest(slotSelector);
      if (!sourceSlot) return false;
      bankEl.appendChild(tile);
      syncSlotPlaceholder(sourceSlot);
      clearSelectedTile();
      try { onChange?.(slots()); } catch (_) {}
      return true;
    }

    function onPointerDown(event) {
      if (!settings.allow_move || isDisabled()) return;
      const tile = event.target.closest(tileSelector);
      if (!tile || !root.contains(tile) || event.isPrimary === false || (event.pointerType === 'mouse' && event.button !== 0)) return;
      const rect = tile.getBoundingClientRect();
      drag = {
        tile,
        pointerId: event.pointerId,
        startX: event.clientX,
        startY: event.clientY,
        offsetX: event.clientX - rect.left,
        offsetY: event.clientY - rect.top,
        moved: false,
        ghost: null
      };
      try { root.setPointerCapture?.(event.pointerId); } catch (_) {}
    }

    function onPointerMove(event) {
      if (!drag || drag.pointerId !== event.pointerId) return;
      if (!drag.moved && Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) < 5) return;
      if (event.cancelable) event.preventDefault();
      if (!drag.moved) {
        drag.moved = true;
        const rect = drag.tile.getBoundingClientRect();
        drag.ghost = drag.tile.cloneNode(true);
        drag.ghost.classList.add('qs-pointer-drag-ghost');
        Object.assign(drag.ghost.style, {
          position: 'fixed', left: '0', top: '0', zIndex: '2147483646',
          pointerEvents: 'none', width: `${rect.width}px`, height: `${rect.height}px`,
          margin: '0', boxSizing: 'border-box', boxShadow: '0 14px 32px rgba(0,0,0,.24)'
        });
        document.body.appendChild(drag.ghost);
        drag.tile.classList.add('dragging');
      }
      drag.ghost.style.transform = `translate3d(${event.clientX - drag.offsetX}px,${event.clientY - drag.offsetY}px,0)`;
      const under = document.elementFromPoint(event.clientX, event.clientY);
      const slot = under?.closest?.(slotSelector);
      const bankEl = under?.closest?.(bankSelector);
      slots().forEach(s => s.classList.toggle('drag-over', s === slot));
      bank()?.classList.toggle('qs-pointer-drop-target', Boolean(bankEl && drag.tile.closest(slotSelector)));
    }

    function onPointerUp(event) {
      if (!drag || drag.pointerId !== event.pointerId) return;
      const current = drag;
      drag = null;
      try { if (root.hasPointerCapture?.(event.pointerId)) root.releasePointerCapture(event.pointerId); } catch (_) {}
      slots().forEach(s => s.classList.remove('drag-over'));
      bank()?.classList.remove('qs-pointer-drop-target');
      current.tile.classList.remove('dragging');
      if (current.ghost) current.ghost.remove();

      if (current.moved) {
        suppressedUntil = Date.now() + 500;
        const under = document.elementFromPoint(event.clientX, event.clientY);
        const slot = under?.closest?.(slotSelector);
        const bankHit = under?.closest?.(bankSelector);
        if (slot && root.contains(slot)) {
          placeInSlot(current.tile, slot);
        } else if (bankHit && root.contains(bankHit)) {
          returnToBank(current.tile);
        } else if (settings.restrict_area) {
          flashInvalid(current.tile);
        }
      }
    }

    function onClick(event) {
      if (isDisabled() || Date.now() < suppressedUntil) return;
      const tile = event.target.closest(tileSelector);
      const slot = event.target.closest(slotSelector);

      if (tile && root.contains(tile)) {
        event.preventDefault();
        const inSlot = tile.closest(slotSelector);
        if (inSlot) {
          if (selectedTile && selectedTile !== tile && settings.allow_swap) {
            placeInSlot(selectedTile, inSlot);
          } else if (settings.allow_return) {
            returnToBank(tile);
          } else {
            selectTile(tile);
          }
          return;
        }
        // Tile is in bank
        const target = (activeSlot && root.contains(activeSlot)) ? activeSlot : (slots().find(s => !tileInSlot(s)) || slots()[0]);
        if (target) {
          placeInSlot(tile, target);
        } else {
          selectTile(tile);
        }
        return;
      }

      if (slot && root.contains(slot)) {
        event.preventDefault();
        if (selectedTile) {
          placeInSlot(selectedTile, slot);
        } else {
          setActiveSlot(activeSlot === slot ? null : slot);
        }
      }
    }

    root.querySelectorAll(tileSelector).forEach(tile => {
      tile.draggable = false;
      tile.style.touchAction = settings.allow_move ? 'none' : 'auto';
      tile.style.userSelect = 'none';
      if (!tile.hasAttribute('tabindex')) tile.tabIndex = 0;
      tile.addEventListener('dragstart', e => e.preventDefault());
    });
    slots().forEach(syncSlotPlaceholder);

    root.addEventListener('pointerdown', onPointerDown, true);
    root.addEventListener('click', onClick, true);
    document.addEventListener('pointermove', onPointerMove, { capture: true, passive: false });
    document.addEventListener('pointerup', onPointerUp, true);
    document.addEventListener('pointercancel', onPointerUp, true);

    return {
      settings,
      sync: () => slots().forEach(syncSlotPlaceholder),
      reset() {
        const bankEl = bank();
        if (!bankEl) return;
        slots().forEach(s => {
          const t = tileInSlot(s);
          if (t) bankEl.appendChild(t);
          syncSlotPlaceholder(s);
        });
        clearSelectedTile();
        setActiveSlot(null);
        try { onChange?.(slots()); } catch (_) {}
      },
      destroy() {
        if (destroyed) return;
        destroyed = true;
        root.removeEventListener('pointerdown', onPointerDown, true);
        root.removeEventListener('click', onClick, true);
        document.removeEventListener('pointermove', onPointerMove, true);
        document.removeEventListener('pointerup', onPointerUp, true);
        document.removeEventListener('pointercancel', onPointerUp, true);
      }
    };
  }

  function mount({ root, zoneSelector, tileSelector, onChange = null, settings = null, tapMode = 'toggle', showControls = true }) {
    return mountPointer({ root, zoneSelector, tileSelector, onChange, settings, tapMode, showControls });
  }

  window.QSDragSort = {
    mount,
    mountPointer,
    mountSlots,
    parseSettings,
    swapNodes,
    DEFAULT_SETTINGS
  };
})();
