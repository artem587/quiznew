(() => {
  'use strict';
  const duel = document.getElementById('arcadeDuel');
  const lanes = document.getElementById('arcadePlayerLanes');
  const stage = document.getElementById('arcadeThreeWorld');
  if (!duel || !lanes) return;

  const template = duel.dataset.template || 'race';
  // Mole has one integrated HTML field with the answer holes; no second 3D scene.
  if (template === 'mole') return;
  const state = { players: [], total: 1, currentIndex: 0 };
  const vehicles = new Map();
  const animated = [];
  const treasureMarkerElements = new Map();
  let treasureMapAnimationFrame = 0;
  let THREE = null;
  let scene = null;
  let renderer = null;
  let camera = null;
  let raceCameraTarget = null;
  let canvasHost = null;
  let raf = 0;
  let lastTime = 0;
  let lastRenderTime = 0;
  let lastDpr = 0;
  let disposed = false;
  let queuedAnswerDetail = null;

  const clamp = (v, min, max) => Math.max(min, Math.min(max, v));
  const isRace = template === 'race';
  const prefersReducedMotion = !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  const isDarkTheme = () => document.documentElement.dataset.theme === 'dark';
  const colorFor = (player, i) => {
    if (player.is_ghost) return 0x8b7cff;
    const palette = [0x1e90ff, 0xff4f6d, 0x2ed573, 0xffa502, 0x9b59ff, 0x00d2c6, 0xff6fd8, 0x5f8cff];
    return palette[i % palette.length];
  };

  function message(text) {
    if (!stage) return;
    duel.dataset.threeError = text;
    const fallback = stage.querySelector('.arcade-three-fallback');
    if (fallback) { fallback.textContent = text; fallback.hidden = false; }
  }

  function createRenderer(host) {
    const gl = document.createElement('canvas').getContext('webgl2', { antialias: true, alpha: true });
    if (!gl) throw new Error('WebGL 2 недоступен');
    // Give the same context to Three.js rather than creating an additional one.
    const canvas = gl.canvas;
    renderer = new THREE.WebGLRenderer({ canvas, context: gl, antialias: true, alpha: true, powerPreference: 'high-performance' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
    renderer.shadowMap.enabled = false;
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.12;
    renderer.setClearColor(0x101827, 1);
    renderer.domElement.className = 'arcade-three-canvas';
    renderer.domElement.setAttribute('aria-hidden', 'true');
    // A single WebGL canvas fills the shared game arena for every participant.
    host.appendChild(renderer.domElement);
    canvasHost = host;
    const fallback = host.querySelector('.arcade-three-fallback');
    if (fallback) fallback.hidden = true;
  }

  function addLights(target, THREERef) {
    const hemi = new THREERef.HemisphereLight(0xeaf6ff, 0x3a4a6b, 2.0);
    target.add(hemi);
    const sun = new THREERef.DirectionalLight(0xfff6e0, 2.4);
    sun.position.set(-14, 28, 12);
    target.add(sun);
    const rim = new THREERef.DirectionalLight(0x79aaff, 0.85);
    rim.position.set(18, 8, -22);
    target.add(rim);
  }

  function material(color, roughness = 0.82, metalness = 0) {
    return new THREE.MeshStandardMaterial({ color, roughness, metalness });
  }

  function setThemeColor(object, lightColor, darkColor) {
    if (!object || !object.material || !object.material.color) return;
    object.userData.themeColors = { light: lightColor, dark: darkColor };
    object.material.color.setHex(isDarkTheme() ? darkColor : lightColor);
  }

  function makeSkyTexture(topHex, midHex, botHex, withStars = false) {
    const c = document.createElement('canvas');
    c.width = 512; c.height = 512;
    const ctx = c.getContext('2d');
    const g = ctx.createLinearGradient(0, 0, 0, 512);
    g.addColorStop(0, topHex);
    g.addColorStop(0.58, midHex);
    g.addColorStop(1, botHex);
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, 512, 512);
    if (withStars) {
      for (let i = 0; i < 90; i++) {
        const sx = (i * 197 + 41) % 512;
        const sy = (i * 113 + 19) % 340;
        ctx.fillStyle = `rgba(255,255,255,${0.35 + (i % 5) * 0.13})`;
        ctx.beginPath();
        ctx.arc(sx, sy, i % 7 === 0 ? 1.8 : 1.0, 0, Math.PI * 2);
        ctx.fill();
      }
    }
    const tex = new THREE.CanvasTexture(c);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
  }

  function makeGrassTexture(baseHex = '#5eb868', stripeHex = '#4ea65a') {
    const c = document.createElement('canvas');
    c.width = 256; c.height = 256;
    const ctx = c.getContext('2d');
    ctx.fillStyle = baseHex;
    ctx.fillRect(0, 0, 256, 256);
    ctx.fillStyle = stripeHex;
    for (let y = 0; y < 256; y += 32) ctx.fillRect(0, y, 256, 16);
    for (let i = 0; i < 420; i++) {
      ctx.fillStyle = i % 2 ? 'rgba(255,255,255,0.06)' : 'rgba(18,64,28,0.08)';
      ctx.fillRect((i * 73) % 256, (i * 47) % 256, 3, 6);
    }
    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = THREE.RepeatWrapping; tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(14, 14);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
  }

  function applySceneTheme() {
    if (!scene || !scene.userData.themeBackground) return;
    const dark = isDarkTheme();
    const background = dark ? scene.userData.themeBackground.dark : scene.userData.themeBackground.light;
    if (scene.userData.themeSkyTextures) {
      scene.background = dark ? scene.userData.themeSkyTextures.dark : scene.userData.themeSkyTextures.light;
    } else {
      scene.background = new THREE.Color(background);
    }
    if (scene.fog) scene.fog.color.setHex(background);
    scene.traverse(object => {
      const colors = object.userData && object.userData.themeColors;
      if (colors && object.material && object.material.color) {
        object.material.color.setHex(dark ? colors.dark : colors.light);
      }
    });
    if (template === 'tower') setTowerWorldStage(scene.userData.towerWorldProgress || 0, true);
  }

  function fitWorldCameraToRoster(players) {
    if (!camera || !players || !players.length || isRace) return;
    if (template === 'rocket' && scene?.userData.rocketLaunch) return;
    const count = players.length;
    const columns = Math.min(8, Math.max(3, Math.ceil(Math.sqrt(count))));
    const rows = Math.max(1, Math.ceil(count / columns));
    const extraRows = Math.max(0, rows - 1);
    if (template === 'tug') {
      const blueRows = Math.ceil(players.filter(p => !p.is_ghost && Number(p.player_slot) % 2 === 1).length / 8);
      const redRows = Math.ceil(players.filter(p => Number(p.player_slot) % 2 === 0 || p.is_ghost).length / 8);
      const teamRows = Math.max(blueRows, redRows, 1);
      camera.position.set(0, 8 + (teamRows - 1) * 0.65, 16 + (teamRows - 1) * 1.85);
      camera.lookAt(0, 1.1, 0);
      camera.far = 160 + teamRows * 10;
    } else if (template === 'rocket') {
      const depth = Math.min(5, extraRows) * 2.8;
      camera.position.set(0, 8.4, 34 + Math.min(5, extraRows) * 1.1);
      camera.userData.arcadeLookAt = new THREE.Vector3(0, 4.2, -depth / 2);
      camera.lookAt(camera.userData.arcadeLookAt);
      camera.fov = clamp(50 + extraRows * 0.8, 50, 56);
      camera.far = 180 + depth * 2;
    } else if (template === 'tower') {
      // As the tower grows, raise and pull back the camera so every new floor
      // remains visible instead of disappearing above the frame.
      const tallest = Math.max(0, ...players.map(player => Number(player.correct_count || 0)));
      const towerHeight = tallest * 0.74;
      const growth = Math.max(0, towerHeight - 5);
      const depth = Math.min(5, extraRows) * 3.0;
      camera.position.set(0, 8.1 + growth * 0.38, 34 + Math.min(5, extraRows) * 1.1 + growth * 0.18);
      camera.lookAt(0, 3.5 + growth * 0.32, -depth / 2);
      camera.fov = clamp(50 + extraRows * 0.8 + growth * 0.10, 50, 63);
      camera.far = 180 + depth * 2 + towerHeight;
    } else if (template === 'treasure') {
      const depth = extraRows * 2;
      camera.position.set(0, 14 + extraRows * 0.35, 28 + extraRows * 0.65);
      camera.lookAt(0, 1.5, -depth / 2);
      camera.far = 180 + depth * 2;
    } else if (template === 'mole') {
      const depth = extraRows * 3;
      const centerZ = 18 - depth / 2;
      camera.position.set(0, 15 + extraRows * 0.25, centerZ + 21 + extraRows * 0.55);
      camera.lookAt(0, 0.3, centerZ);
      camera.far = 160 + depth * 2;
    } else if (template === 'bird') {
      const depth = extraRows * 7;
      camera.position.set(0, 10 + extraRows * 0.9, 27 + extraRows * 3.2);
      camera.lookAt(0, 6, -depth / 2);
      camera.far = 220 + depth * 2;
    }
    camera.fov = (template === 'rocket' || template === 'tower')
      ? clamp(50 + extraRows * 0.8, 50, 56)
      : Math.min(78, 48 + extraRows * 1.15);
    camera.updateProjectionMatrix();
  }

  function box(parent, size, color, position, opts = {}) {
    const mesh = new THREE.Mesh(new THREE.BoxGeometry(...size), material(color, opts.roughness ?? 0.82, opts.metalness ?? 0));
    mesh.position.set(...position);
    if (opts.rotation) mesh.rotation.set(...opts.rotation);
    if (opts.cast !== false) mesh.castShadow = true;
    parent.add(mesh);
    return mesh;
  }

  function sphere(parent, radius, color, position, scale = [1, 1, 1]) {
    const mesh = new THREE.Mesh(new THREE.SphereGeometry(radius, 16, 12), material(color));
    mesh.position.set(...position);
    mesh.scale.set(...scale);
    parent.add(mesh);
    return mesh;
  }

  function cylinder(parent, radiusTop, radiusBottom, height, color, position, rotation = [0, 0, 0], segments = 12) {
    const mesh = new THREE.Mesh(new THREE.CylinderGeometry(radiusTop, radiusBottom, height, segments), material(color));
    mesh.position.set(...position);
    mesh.rotation.set(...rotation);
    mesh.castShadow = true;
    parent.add(mesh);
    return mesh;
  }

  function addTree(parent, x, z, scale = 1) {
    cylinder(parent, 0.16 * scale, 0.24 * scale, 1.6 * scale, 0x7b543a, [x, 0.8 * scale, z]);
    const tiers = [
      [1.05, 1.55, 1.75, 0x3a9458],
      [0.82, 1.35, 2.55, 0x48a864],
      [0.56, 1.10, 3.25, 0x5cc074]
    ];
    for (const [r, h, y, col] of tiers) {
      const cone = new THREE.Mesh(new THREE.ConeGeometry(r * scale, h * scale, 12), material(col, 0.68, 0.04));
      cone.position.set(x, y * scale, z);
      parent.add(cone);
    }
  }

  function circuitOffset(angle) {
    return 2.5 * Math.sin(3 * angle + 0.3) + 1.2 * Math.sin(5 * angle - 0.8);
  }

  function circuitRing(innerRadius, outerRadius, color, roughness = 0.82) {
    const geometry = new THREE.RingGeometry(innerRadius, outerRadius, 180);
    const positions = geometry.attributes.position;
    for (let i = 0; i < positions.count; i++) {
      const x = positions.getX(i);
      const y = positions.getY(i);
      const radius = Math.hypot(x, y);
      const angle = -Math.atan2(y, x);
      const scale = (radius + circuitOffset(angle)) / radius;
      positions.setXY(i, x * scale, y * scale);
    }
    positions.needsUpdate = true;
    geometry.computeVertexNormals();
    const mesh = new THREE.Mesh(geometry, material(color, roughness));
    mesh.rotation.x = -Math.PI / 2;
    mesh.scale.x = 1.36;
    mesh.position.y = 0.025;
    return mesh;
  }

  function addCircuitDashes(parent, radius, count = 96, color = 0xf5edcf) {
    for (let i = 0; i < count; i++) {
      const angle = (i / count) * Math.PI * 2;
      const r = radius + circuitOffset(angle);
      const x = Math.cos(angle) * r * 1.36;
      const z = Math.sin(angle) * r;
      const derivative = 7.5 * Math.cos(3 * angle + 0.3) + 6 * Math.cos(5 * angle - 0.8);
      const tangentX = 1.36 * (derivative * Math.cos(angle) - r * Math.sin(angle));
      const tangentZ = derivative * Math.sin(angle) + r * Math.cos(angle);
      const dash = box(parent, [0.13, 0.045, 0.9], color, [x, 0.10, z], { roughness: 0.9, cast: false });
      dash.rotation.y = Math.atan2(-tangentX, -tangentZ);
    }
  }

  function buildRaceScene() {
    scene = new THREE.Scene();
    const dark = isDarkTheme();
    const sky = dark ? 0x17253b : 0x8ad4ff;
    scene.userData.themeBackground = { light: 0x8ad4ff, dark: 0x17253b };
    scene.userData.themeSkyTextures = {
      light: makeSkyTexture('#3b8de6', '#86d2ff', '#e4f6ff'),
      dark: makeSkyTexture('#0c142c', '#1c2f59', '#2b4275', true)
    };
    scene.background = dark ? scene.userData.themeSkyTextures.dark : scene.userData.themeSkyTextures.light;
    scene.fog = new THREE.Fog(sky, 65, 165);
    addLights(scene, THREE);
    camera = new THREE.PerspectiveCamera(62, 1, 0.1, 280);
    camera.rotation.order = 'YXZ'; // yaw/pitch/roll order keeps the horizon stable
    camera.up.set(0, 1, 0);
    camera.position.set(0, 2.45, -5.5);
    camera.lookAt(0, 1.05, 17);
    raceCameraTarget = new THREE.PerspectiveCamera(62, 1, 0.1, 280);
    cameraDashboard(camera);
    const groundMat = new THREE.MeshStandardMaterial({ map: makeGrassTexture('#61b867', '#53a85a'), color: dark ? 0x456b52 : 0xffffff, roughness: 0.88 });
    const ground = new THREE.Mesh(new THREE.PlaneGeometry(180, 180), groundMat);
    setThemeColor(ground, 0x4d875a, 0x263f37);
    ground.rotation.x = -Math.PI / 2;
    ground.position.y = -0.2;
    scene.add(ground);

    const road = circuitRing(11, 26.5, dark ? 0x202a38 : 0x303846, 0.96);
    setThemeColor(road, 0x303846, 0x202a38);
    scene.add(road);
    const outer = circuitRing(26.5, 27.15, dark ? 0x7e8da1 : 0xd5dce3);
    setThemeColor(outer, 0xd5dce3, 0x7e8da1);
    outer.position.y = 0.06; scene.add(outer);
    const inner = circuitRing(10.35, 11, dark ? 0x7e8da1 : 0xd5dce3);
    setThemeColor(inner, 0xd5dce3, 0x7e8da1);
    inner.position.y = 0.06; scene.add(inner);
    const laneLine = circuitRing(18.65, 18.82, 0xf6edc8, 0.96);
    laneLine.material = new THREE.MeshBasicMaterial({ color: 0xf6edc8, side: THREE.DoubleSide });
    laneLine.position.y = 0.09; scene.add(laneLine);
    addCircuitDashes(scene, 15.1, 92, 0xf1ead2);
    addCircuitDashes(scene, 22.5, 92, 0xf1ead2);
    // Red/white kerbs around the outer racing edge make the circuit legible at speed.
    for (let i = 0; i < 120; i++) {
      const angle = (i / 120) * Math.PI * 2;
      const r = 27.45 + circuitOffset(angle);
      const x = Math.cos(angle) * r * 1.36;
      const z = Math.sin(angle) * r;
      const derivative = 7.5 * Math.cos(3 * angle + 0.3) + 6 * Math.cos(5 * angle - 0.8);
      const tangentX = 1.36 * (derivative * Math.cos(angle) - r * Math.sin(angle));
      const tangentZ = derivative * Math.sin(angle) + r * Math.cos(angle);
      const kerb = box(scene, [1.05, 0.12, 0.78], i % 2 ? 0xf1f3f5 : 0xd94c52, [x, 0.12, z], { roughness: 0.72 });
      kerb.rotation.y = Math.atan2(-tangentX, -tangentZ);
    }
    const finish = new THREE.Group();
    for (let x = -2; x <= 2; x++) for (let z = 0; z < 2; z++) {
      box(finish, [0.62, 0.035, 0.62], (x + z) % 2 ? 0x182333 : 0xffffff, [x * 0.62, 0.11, 19.6 + z * 0.62]);
    }
    scene.add(finish);
    // Grandstands, barriers and trees make the circuit feel like a real arena.
    for (let i = 0; i < 32; i++) {
      const a = i / 32 * Math.PI * 2;
      const x = Math.cos(a) * 34;
      const z = Math.sin(a) * 26;
      if (i % 4 === 0) {
        const stand = new THREE.Group();
        box(stand, [5.8, 1.6, 2.4], 0xf3f0e8, [0, 0.8, 0]);
        box(stand, [5.4, 0.5, 1.4], 0x3b82f6, [0, 1.75, 0.25]);
        box(stand, [5.4, 0.5, 1.0], 0xff5d8f, [0, 2.15, -0.35]);
        const roof = box(stand, [6.2, 0.28, 3.0], i % 8 === 0 ? 0xff6b4a : 0x38bdf8, [0, 3.25, 0]);
        roof.rotation.x = 0.08;
        box(stand, [6.2, 0.14, 0.22], 0xfff5d6, [0, 3.12, 1.45]);
        for (const px of [-2.6, 2.6]) cylinder(stand, 0.11, 0.11, 1.8, 0xdbe4ef, [px, 2.4, 1.1]);
        stand.position.set(x, 0, z);
        stand.lookAt(0, 0, 0);
        scene.add(stand);
      } else if (i % 4 === 2) {
        const hill = sphere(scene, 4.5, 0x5cb868, [x * 1.15, -0.5, z * 1.15], [1.4, 0.55, 1.2]);
        hill.material.roughness = 0.9;
        addTree(scene, x, z, 0.95 + (i % 2) * 0.2);
      } else {
        addTree(scene, x, z, 0.88 + (i % 3) * 0.15);
      }
    }
    for (let i = 0; i < 10; i++) {
      const a = i / 10 * Math.PI * 2;
      const x = Math.cos(a) * 37;
      const z = Math.sin(a) * 29;
      cylinder(scene, 0.13, 0.18, 9, 0x536477, [x, 4.5, z]);
      sphere(scene, 0.42, 0xfff2c4, [x, 9, z], [1.8, 0.35, 0.35]);
    }
    // Small timing gantry and sponsor boards turn the ring into a recognisable race venue.
    const gantry = new THREE.Group();
    for (const x of [-5.3, 5.3]) {
      box(gantry, [0.28, 5.1, 0.32], 0x52677f, [x, 2.55, 0]);
      box(gantry, [0.54, 0.42, 0.42], 0xf1f4f8, [x, 4.85, 0]);
    }
    box(gantry, [11.0, 0.52, 0.5], 0x1d2b40, [0, 5.0, 0]);
    for (let i = 0; i < 8; i++) {
      const lamp = sphere(gantry, 0.14, i < 4 ? 0xe34d50 : 0x62d68d, [-3.5 + i, 4.65, 0.29], [1, 0.55, 0.55]);
      lamp.material.emissive = new THREE.Color(i < 4 ? 0x7a1820 : 0x135c36);
      lamp.material.emissiveIntensity = 0.42;
    }
    scene.add(gantry);
    // Build low-poly cars visible from the shared cockpit camera.
    return scene;
  }

  function makeCar(color, ghost = false) {
    // Smooth, low-poly sports coupe assembled from ellipsoids and rounded parts.
    // It is deliberately self-contained: no remote GLTF model or texture is required.
    const group = new THREE.Group();
    const paint = new THREE.MeshStandardMaterial({ color, roughness: 0.28, metalness: 0.42 });
    const glass = new THREE.MeshStandardMaterial({ color: ghost ? 0x7b8eaf : 0x86c8e8, roughness: 0.18, metalness: 0.12 });
    const darkGlass = new THREE.MeshStandardMaterial({ color: 0x18283d, roughness: 0.2, metalness: 0.08 });
    const rubber = material(0x111722, 0.92, 0.02);
    const rimMat = material(ghost ? 0xd2d9f2 : 0xe4edf7, 0.28, 0.72);
    const lampMat = new THREE.MeshStandardMaterial({ color: 0xfff2c6, emissive: 0xffd889, emissiveIntensity: 0.48 });
    const tailMat = new THREE.MeshStandardMaterial({ color: 0xe64b56, emissive: 0x9f1d2b, emissiveIntensity: 0.35 });

    const ellipsoid = (name, size, position, materialRef) => {
      const mesh = new THREE.Mesh(new THREE.SphereGeometry(1, 24, 16), materialRef);
      mesh.name = name;
      mesh.scale.set(...size);
      mesh.position.set(...position);
      mesh.castShadow = true;
      mesh.receiveShadow = true;
      group.add(mesh);
      return mesh;
    };

    const body = ellipsoid('car-body', [0.86, 0.30, 1.66], [0, 0.58, 0.02], paint);
    ellipsoid('front-hood', [0.70, 0.22, 0.77], [0, 0.60, -1.02], paint);
    ellipsoid('rear-deck', [0.75, 0.21, 0.62], [0, 0.62, 0.93], paint);
    ellipsoid('cockpit', [0.62, 0.39, 0.79], [0, 0.91, -0.12], glass);
    ellipsoid('roof', [0.45, 0.16, 0.48], [0, 1.23, -0.12], paint);
    ellipsoid('front-windscreen', [0.53, 0.23, 0.12], [0, 0.97, -0.73], darkGlass).rotation.x = -0.28;
    ellipsoid('rear-window', [0.50, 0.20, 0.12], [0, 0.98, 0.55], darkGlass).rotation.x = 0.34;

    // Four rounded tyres with metallic hubs and fine rim rings.
    for (const x of [-0.79, 0.79]) for (const z of [-0.94, 0.91]) {
      const tyre = new THREE.Mesh(new THREE.CylinderGeometry(0.34, 0.34, 0.25, 20), rubber);
      tyre.rotation.z = Math.PI / 2;
      tyre.position.set(x, 0.38, z);
      tyre.castShadow = true;
      group.add(tyre);
      const rim = new THREE.Mesh(new THREE.TorusGeometry(0.205, 0.045, 8, 18), rimMat);
      rim.rotation.y = Math.PI / 2;
      rim.position.set(x * 1.015, 0.38, z);
      group.add(rim);
      const hub = new THREE.Mesh(new THREE.CylinderGeometry(0.085, 0.085, 0.27, 12), material(0x4a586a, 0.28, 0.8));
      hub.rotation.z = Math.PI / 2;
      hub.position.set(x * 1.02, 0.38, z);
      group.add(hub);
    }

    for (const x of [-0.48, 0.48]) {
      ellipsoid('headlight', [0.16, 0.075, 0.07], [x, 0.59, -1.56], lampMat);
      ellipsoid('tail-light', [0.15, 0.075, 0.065], [x, 0.62, 1.54], tailMat);
    }
    const splitter = box(group, [1.35, 0.075, 0.22], 0x1c2634, [0, 0.36, -1.62]);
    splitter.rotation.x = -0.04;
    const diffuser = box(group, [1.30, 0.075, 0.22], 0x202b3a, [0, 0.38, 1.56]);
    const spoilerSupportL = cylinder(group, 0.045, 0.045, 0.42, 0x303d50, [-0.45, 0.88, 1.22]);
    const spoilerSupportR = cylinder(group, 0.045, 0.045, 0.42, 0x303d50, [0.45, 0.88, 1.22]);
    const spoiler = box(group, [1.35, 0.09, 0.34], ghost ? 0xc5c8f4 : 0x202a39, [0, 1.10, 1.30]);
    spoiler.rotation.x = -0.06;
    // Hood racing stripe, front grille, side intakes and mirrors give each coupe
    // a readable silhouette from both the chase camera and distant overview.
    box(group, [0.08, 0.035, 1.15], 0xf4f7fb, [-0.11, 0.815, -1.06]);
    box(group, [0.08, 0.035, 1.15], 0xf4f7fb, [0.11, 0.815, -1.06]);
    // Driver helmet visible inside the glass cockpit + rear wing endplates.
    ellipsoid('driver-helmet', [0.21, 0.21, 0.23], [0, 0.98, -0.05], material(ghost ? 0xd2d8ff : 0xfff3d6, 0.25, 0.15));
    box(group, [0.34, 0.09, 0.04], 0x162233, [0, 1.00, -0.25]);
    for (const side of [-1, 1]) {
      box(group, [0.045, 0.22, 0.36], ghost ? 0x9aa4f5 : 0x182231, [side * 0.68, 1.09, 1.30]);
      const boost = new THREE.Mesh(new THREE.ConeGeometry(0.085, 0.42, 10), new THREE.MeshBasicMaterial({ color: ghost ? 0xa39eff : 0x52e5ff, transparent: true, opacity: 0.72 }));
      boost.rotation.x = Math.PI / 2;
      boost.position.set(side * 0.43, 0.34, 1.92);
      group.add(boost);
    }
    box(group, [0.9, 0.12, 0.08], 0x182432, [0, 0.48, -1.59]);
    for (let vent = -2; vent <= 2; vent++) box(group, [0.045, 0.04, 0.06], 0x738497, [vent * 0.14, 0.49, -1.64]);
    for (const side of [-1, 1]) {
      const mirror = ellipsoid('side-mirror', [0.16, 0.09, 0.20], [side * 0.72, 1.02, -0.48], paint);
      mirror.rotation.z = side * 0.12;
      box(group, [0.08, 0.035, 0.52], 0x253246, [side * 0.82, 0.56, -0.12]);
      const exhaust = cylinder(group, 0.075, 0.09, 0.24, 0x77818c, [side * 0.43, 0.34, 1.68], [Math.PI / 2, 0, 0], 10);
      exhaust.material.metalness = 0.8;
    }

    group.userData.carBody = body;
    group.userData.carBodyBaseScale = body.scale.clone();
    group.userData.carWheels = group.children.filter(child => child.geometry && child.geometry.type === 'CylinderGeometry');
    group.userData.carSpoiler = spoiler;
    return group;
  }

  function cameraDashboard(cam) {
    const dash = new THREE.Mesh(new THREE.BoxGeometry(3.6, 0.62, 1.0), material(0x131c2b, 0.5, 0.25));
    dash.position.set(0, -0.78, -1.45); cam.add(dash);
    const consolePanel = new THREE.Mesh(new THREE.BoxGeometry(1.5, 0.18, 0.54), material(0x31485a, 0.42, 0.3));
    consolePanel.position.set(0, -0.45, -1.05); cam.add(consolePanel);
    const wheel = new THREE.Mesh(new THREE.TorusGeometry(0.47, 0.075, 10, 32), material(0x101723, 0.48, 0.35));
    wheel.position.set(0, -0.5, -0.94); cam.add(wheel);
    const hub = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.12, 0.12, 16), material(0x6b7b8c, 0.35, 0.6));
    hub.rotation.x = Math.PI / 2; hub.position.set(0, -0.5, -0.93); cam.add(hub);
    for (const side of [-1, 1]) {
      const pillar = new THREE.Mesh(new THREE.BoxGeometry(0.16, 1.5, 0.22), material(0x172131));
      pillar.position.set(side * 1.78, 0.42, -1.2); cam.add(pillar);
    }
  }

  function updateRacePlayers() {
    if (!scene) return;
    const liveKeys = new Set();
    const maxProgress = Math.max(5, state.total * 5);
    const raceLanes = 4;
    const carsPerLane = Math.max(1, Math.ceil(state.players.length / raceLanes));
    let follow = state.players.find(player => player.is_self) || state.players.find(player => !player.is_ghost) || state.players[0] || null;

    state.players.forEach((player, i) => {
      const key = player.is_ghost ? 'ghost' : String(player.player_slot);
      liveKeys.add(key);
      let car = vehicles.get(key);
      const isNewCar = !car;
      if (!car) {
        car = makeCar(colorFor(player, i), !!player.is_ghost);
        scene.add(car);
        vehicles.set(key, car);
      }
      const progress = clamp(Number(player.progress || 0) / maxProgress, 0, 0.98);
      // Participants share one ring circuit. Four concentric lanes and staggered
      // grid offsets keep every car visible without creating duplicate viewports.
      const laneIndex = i % raceLanes;
      const gridIndex = Math.floor(i / raceLanes);
      const t = progress * Math.PI * 2 + (gridIndex / carsPerLane) * Math.PI * 2;
      const baseRadius = 14.1 + laneIndex * 2.05;
      const radius = baseRadius + circuitOffset(t);
      const radiusDerivative = 7.5 * Math.cos(3 * t + 0.3) + 6 * Math.cos(5 * t - 0.8);
      const x = Math.cos(t) * radius * 1.36;
      const z = Math.sin(t) * radius;
      const tangentX = 1.36 * (radiusDerivative * Math.cos(t) - radius * Math.sin(t));
      const tangentZ = radiusDerivative * Math.sin(t) + radius * Math.cos(t);
      const targetPosition = new THREE.Vector3(x, 0, z);
      const targetRotation = new THREE.Quaternion().setFromEuler(
        new THREE.Euler(0, Math.atan2(-tangentX, -tangentZ), 0)
      );
      if (!car.userData.raceTargetPosition) {
        car.position.copy(targetPosition);
        car.quaternion.copy(targetRotation);
        car.userData.raceTargetPosition = targetPosition.clone();
        car.userData.raceTargetRotation = targetRotation.clone();
      } else {
        car.userData.raceTargetPosition.copy(targetPosition);
        car.userData.raceTargetRotation.copy(targetRotation);
      }
      // Answer feedback follows the same curved circuit tangent as the car.
      const tangentLength = Math.hypot(tangentX, tangentZ) || 1;
      car.userData.trackTangent = {
        x: tangentX / tangentLength,
        z: tangentZ / tangentLength
      };
      car.userData.progress = progress;
      const correctCount = Number(player.correct_count || 0);
      const wrongCount = Number(player.wrong_count || 0);
      const previousCorrect = Number(car.userData.lastCorrectCount ?? correctCount);
      const previousWrong = Number(car.userData.lastWrongCount ?? wrongCount);
      if (!isNewCar && (correctCount > previousCorrect || wrongCount > previousWrong)) {
        car.userData.answerMotion = {
          started: performance.now(), correct: correctCount > previousCorrect,
          baseY: car.position.y, baseX: car.position.x, baseZ: car.position.z,
          baseRotZ: car.rotation.z, tangentX: tangentX / tangentLength, tangentZ: tangentZ / tangentLength
        };
      }
      car.userData.lastCorrectCount = correctCount;
      car.userData.lastWrongCount = wrongCount;
    });

    for (const [key, car] of vehicles) {
      if (!liveKeys.has(key)) { scene.remove(car); vehicles.delete(key); }
    }

    if (follow && camera) {
      const followIndex = state.players.indexOf(follow);
      const laneIndex = Math.max(0, followIndex) % raceLanes;
      const gridIndex = Math.floor(Math.max(0, followIndex) / raceLanes);
      const carsInLane = Math.max(1, Math.ceil(state.players.length / raceLanes));
      const progress = clamp(Number(follow.progress || 0) / maxProgress, 0, 0.98);
      const t = progress * Math.PI * 2 + (gridIndex / carsInLane) * Math.PI * 2;
      const radius = 14.1 + laneIndex * 2.05 + circuitOffset(t);
      const radiusDerivative = 7.5 * Math.cos(3 * t + 0.3) + 6 * Math.cos(5 * t - 0.8);
      const x = Math.cos(t) * radius * 1.36;
      const z = Math.sin(t) * radius;
      const tangentX = 1.36 * (radiusDerivative * Math.cos(t) - radius * Math.sin(t));
      const tangentZ = radiusDerivative * Math.sin(t) + radius * Math.cos(t);
      const tangentLength = Math.hypot(tangentX, tangentZ) || 1;
      const forwardX = tangentX / tangentLength;
      const forwardZ = tangentZ / tangentLength;
      raceCameraTarget.up.set(0, 1, 0);
      raceCameraTarget.position.set(x - forwardX * 6.2, 2.45, z - forwardZ * 6.2);
      raceCameraTarget.lookAt(x + forwardX * 20, 1.15, z + forwardZ * 20);
    }
  }

  function createPerson(teamColor, pose = 0) {
    const person = new THREE.Group();
    const skin = material(0xe7b994, 0.86, 0);
    const shirt = material(teamColor, 0.66, 0.06);
    const trim = material(teamColor === 0x287dc8 ? 0xa9e0ff : 0xffc0b5, 0.42, 0.12);
    const trousers = material(0x26364c, 0.82, 0.03);
    const boots = material(0x182333, 0.48, 0.12);
    // Rounded torso, shoulders and a contrasting team sash.
    const torso = new THREE.Mesh(new THREE.CapsuleGeometry(0.34, 0.66, 5, 10), shirt);
    torso.position.set(0, 1.12, 0.02); torso.rotation.z = 0.22; person.add(torso);
    sphere(person, 0.37, shirt, [0, 1.43, 0.02], [1.12, 0.74, 0.9]);
    const sash = box(person, [0.13, 0.76, 0.72], trim.color.getHex(), [0.16, 1.12, -0.01]);
    sash.rotation.z = 0.22;
    // A friendly face with hair, ears and visible eyes, oriented toward the rope.
    sphere(person, 0.34, 0xf0c9a9, [0, 1.95, -0.04], [0.92, 1.05, 0.92]);
    sphere(person, 0.35, 0x3c2d2a, [0, 2.16, 0.02], [1.0, 0.56, 0.93]);
    const headband = new THREE.Mesh(new THREE.TorusGeometry(0.32, 0.045, 8, 20), trim);
    headband.rotation.x = Math.PI / 2;
    headband.position.set(0, 2.09, -0.02);
    person.add(headband);
    for (const x of [-0.13, 0.13]) {
      sphere(person, 0.045, 0x172337, [x, 1.98, -0.335]);
      sphere(person, 0.022, 0xffffff, [x - 0.012, 1.995, -0.356]);
    }
    const smile = new THREE.Mesh(new THREE.TorusGeometry(0.095, 0.018, 6, 14, Math.PI), material(0x8d5146));
    smile.position.set(0, 1.82, -0.33); smile.rotation.z = Math.PI; person.add(smile);
    sphere(person, 0.075, skin, [-0.32, 1.91, -0.02]); sphere(person, 0.075, skin, [0.32, 1.91, -0.02]);
    // Arms reach forward to grip the rope; gloves remain visible during the pull animation.
    const armL = cylinder(person, 0.095, 0.12, 1.05, 0xe1b18d, [-0.32, 1.35, -0.58], [-Math.PI / 2, 0, -0.08], 10);
    const armR = cylinder(person, 0.095, 0.12, 1.05, 0xe1b18d, [0.32, 1.35, -0.58], [-Math.PI / 2, 0, 0.08], 10);
    sphere(person, 0.14, trim.color.getHex(), [-0.33, 1.32, -1.08]);
    sphere(person, 0.14, trim.color.getHex(), [0.33, 1.32, -1.08]);
    // Braced legs and broad shoes give the pull pose a grounded stance.
    const legL = cylinder(person, 0.12, 0.14, 0.74, 0x26364c, [-0.17, 0.48, 0.06], [0, 0, -0.34], 10);
    const legR = cylinder(person, 0.12, 0.14, 0.74, 0x26364c, [0.17, 0.48, 0.06], [0, 0, 0.36], 10);
    sphere(person, 0.17, 0x182333, [-0.23, 0.11, -0.18], [1.25, 0.54, 1.65]);
    sphere(person, 0.17, 0x182333, [0.23, 0.11, -0.18], [1.25, 0.54, 1.65]);
    person.userData.limbs = [armL, armR, legL, legR];
    person.userData.torso = torso;
    person.userData.headBob = person.children[5] || null;
    person.userData.pose = pose;
    return person;
  }

  function makeRocket(color) {
    const group = new THREE.Group();
    const hull = new THREE.MeshStandardMaterial({ color: 0xf0f4fb, roughness: 0.3, metalness: 0.35 });
    const accent = new THREE.MeshStandardMaterial({ color, roughness: 0.34, metalness: 0.32 });
    const darkMetal = material(0x344456, 0.28, 0.82);
    const windowMat = new THREE.MeshStandardMaterial({ color: 0x77d8f5, roughness: 0.14, metalness: 0.28, emissive: 0x0b668e, emissiveIntensity: 0.28 });
    cylinder(group, 0.46, 0.46, 2.55, 0xf3f6fb, [0, 0.02, 0], [0, 0, 0], 20);
    const nose = new THREE.Mesh(new THREE.ConeGeometry(0.46, 1.0, 20), accent); nose.position.y = 1.78; group.add(nose);
    cylinder(group, 0.475, 0.475, 0.16, accent.color.getHex(), [0, -0.9, 0], [0, 0, 0], 20);
    cylinder(group, 0.47, 0.47, 0.12, 0xd9e2ed, [0, 0.95, 0], [0, 0, 0], 20);
    // Three illuminated portholes on the visible side of the fuselage.
    for (const y of [0.64, 0.12, -0.42]) {
      const ring = new THREE.Mesh(new THREE.TorusGeometry(0.15, 0.035, 8, 18), darkMetal);
      ring.position.set(0, y, 0.455); group.add(ring);
      const glass = sphere(group, 0.12, 0x77d8f5, [0, y, 0.46], [1, 1, 0.26]);
      glass.material = windowMat;
    }
    // 4-way aerodynamic fins with metallic leading edges + stage ring.
    cylinder(group, 0.48, 0.48, 0.08, 0x344456, [0, -0.15, 0], [0, 0, 0], 20);
    for (const side of [-1, 1]) {
      const fin = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.92, 0.72), accent);
      fin.position.set(side * 0.48, -0.77, 0.0); fin.rotation.z = side * -0.22; group.add(fin);
      const finEdge = box(group, [0.055, 0.74, 0.08], 0xe8edf4, [side * 0.54, -0.79, 0.28]);
      finEdge.rotation.z = side * -0.22;
      const finZ = new THREE.Mesh(new THREE.BoxGeometry(0.72, 0.92, 0.16), accent);
      finZ.position.set(0.0, -0.77, side * 0.48); finZ.rotation.x = side * 0.22; group.add(finZ);
    }
    cylinder(group, 0.27, 0.38, 0.55, 0x344456, [0, -1.5, 0], [0, 0, 0], 16);
    const nozzleRing = new THREE.Mesh(new THREE.TorusGeometry(0.32, 0.075, 8, 24), darkMetal);
    nozzleRing.position.y = -1.78; nozzleRing.rotation.x = Math.PI / 2; group.add(nozzleRing);
    const flame = new THREE.Mesh(new THREE.ConeGeometry(0.27, 1.12, 14), new THREE.MeshBasicMaterial({ color: 0xff9c41 }));
    flame.position.y = -2.27; flame.rotation.z = Math.PI; group.add(flame);
    const innerFlame = new THREE.Mesh(new THREE.ConeGeometry(0.14, 0.82, 12), new THREE.MeshBasicMaterial({ color: 0xffefb0 }));
    innerFlame.position.y = -2.3; innerFlame.rotation.z = Math.PI; group.add(innerFlame);
    const glow = new THREE.Mesh(new THREE.SphereGeometry(0.38, 12, 10), new THREE.MeshBasicMaterial({ color: 0xff8b37, transparent: true, opacity: 0.24, depthWrite: false }));
    glow.position.y = -2.35; glow.scale.set(1, 1.45, 1); group.add(glow);
    group.userData.flame = flame;
    group.userData.innerFlame = innerFlame;
    group.userData.flameGlow = glow;
    return group;
  }

  function makeTowerFloor(playerColor, floorIndex) {
    const floor = new THREE.Group();
    const palette = [playerColor, 0xd7e2ee, 0x9ec9d8, 0xf1c36f, 0xc9b5e8];
    const mainColor = floorIndex === 0 ? 0x8b9caf : palette[floorIndex % palette.length];
    const face = box(floor, [2.72, 0.56, 2.72], mainColor, [0, 0, 0], { roughness: 0.7 });
    face.material = new THREE.MeshStandardMaterial({ color: mainColor, roughness: 0.64, metalness: 0.08 });
    box(floor, [2.86, 0.10, 2.86], floorIndex % 2 ? 0xe9f2f7 : 0xf6d17a, [0, 0.31, 0], { roughness: 0.46, metalness: 0.2 });
    box(floor, [2.82, 0.08, 2.82], 0x53677c, [0, -0.31, 0], { roughness: 0.8 });
    // Front façade: framed windows, lit interiors and an entrance panel.
    for (const x of [-0.72, 0.72]) {
      box(floor, [0.56, 0.34, 0.075], 0x263d58, [x, 0.02, 1.37]);
      box(floor, [0.44, 0.23, 0.035], floorIndex % 3 === 0 ? 0x8dd9f1 : 0xf6e3a8, [x, 0.03, 1.415]);
      box(floor, [0.035, 0.32, 0.04], 0xeef4f7, [x, 0.02, 1.44]);
    }
    box(floor, [0.42, 0.47, 0.09], 0x4d6175, [0, -0.04, 1.39]);
    box(floor, [0.16, 0.06, 0.035], 0xf4d27a, [0.08, -0.06, 1.445]);
    // Corner pillars and small parapets create an architectural silhouette from above.
    for (const x of [-1.29, 1.29]) for (const z of [-1.29, 1.29]) {
      box(floor, [0.12, 0.52, 0.12], 0xf3eee3, [x, 0, z]);
      sphere(floor, 0.10, 0xf5d58a, [x, 0.29, z], [1, 0.35, 1]);
    }
    if (floorIndex % 3 === 2) {
      box(floor, [0.92, 0.10, 0.48], 0x6a9f75, [0, 0.39, -0.78]);
      for (let plant = -1; plant <= 1; plant++) sphere(floor, 0.10, 0x4b9b67, [plant * 0.27, 0.50, -0.78], [0.8, 1.4, 0.8]);
    }
    floor.userData.spawnedAt = performance.now();
    floor.userData.baseScale = 1;
    floor.scale.set(1, 0.06, 1);
    return floor;
  }

  function makeAnimal(kind) {
    const g = new THREE.Group();
    const coats = { mole: 0x8d6554, fox: 0xe78944, frog: 0x68bb75, rabbit: 0xf0e6df, hedgehog: 0x99734f, owl: 0x9378ae };
    const c = coats[kind] || coats.mole;
    sphere(g, 0.56, c, [0, 0.9, 0], [1.08, 0.88, 0.92]);
    if (kind === 'rabbit') {
      sphere(g, 0.18, c, [-0.22, 1.58, 0], [0.56, 2.0, 0.48]);
      sphere(g, 0.18, c, [0.22, 1.58, 0], [0.56, 2.0, 0.48]);
    } else if (kind === 'fox') {
      const ear1 = new THREE.Mesh(new THREE.ConeGeometry(0.2, 0.55, 6), material(c)); ear1.position.set(-0.38, 1.5, 0); g.add(ear1);
      const ear2 = ear1.clone(); ear2.position.x = 0.38; g.add(ear2);
    } else if (kind === 'frog') {
      sphere(g, 0.2, c, [-0.35, 1.38, 0], [1, 1.2, 1]); sphere(g, 0.2, c, [0.35, 1.38, 0], [1, 1.2, 1]);
    } else if (kind === 'owl') {
      const ear1 = new THREE.Mesh(new THREE.ConeGeometry(0.22, 0.42, 6), material(c)); ear1.position.set(-0.36, 1.45, 0); g.add(ear1);
      const ear2 = ear1.clone(); ear2.position.x = 0.36; g.add(ear2);
      sphere(g, 0.18, 0xffe8ba, [-0.23, 1.0, 0.48]); sphere(g, 0.18, 0xffe8ba, [0.23, 1.0, 0.48]);
    } else if (kind === 'hedgehog') {
      for (let i = -2; i <= 2; i++) { const spine = new THREE.Mesh(new THREE.ConeGeometry(0.13, 0.6, 5), material(0x5b4034)); spine.position.set(i * 0.2, 1.45, -0.18); spine.rotation.z = i * 0.12; g.add(spine); }
    } else {
      sphere(g, 0.16, 0xe7a1a0, [0, 0.78, 0.53], [1.15, 0.72, 0.7]);
    }
    for (const x of [-0.2, 0.2]) sphere(g, 0.055, 0x171b26, [x, 1.0, 0.51]);
    return g;
  }

  function makeBird(color = 0xffd04f) {
    const bird = new THREE.Group();
    const body = sphere(bird, 0.78, color, [0, 0, 0], [1.18, 0.9, 1]);
    sphere(bird, 0.35, 0xfff0d7, [0.25, -0.12, 0.58], [0.95, 0.8, 0.3]);
    const beak = new THREE.Mesh(new THREE.ConeGeometry(0.28, 0.72, 5), material(0xf28b38));
    beak.rotation.z = -Math.PI / 2; beak.position.set(0.88, 0.03, 0.2); bird.add(beak);
    for (const side of [-1, 1]) {
      sphere(bird, 0.155, 0xffffff, [0.45, 0.24, side * 0.64], [0.95, 1.05, 0.55]);
      sphere(bird, 0.095, 0x182235, [0.49, 0.24, side * 0.69]);
      sphere(bird, 0.036, 0xffffff, [0.51, 0.28, side * 0.72]);
      sphere(bird, 0.11, 0xff8f9b, [0.36, -0.02, side * 0.68], [1.1, 0.7, 0.45]);
    }
    for (let crest = 0; crest < 3; crest++) {
      const tuft = new THREE.Mesh(new THREE.ConeGeometry(0.11, 0.38, 6), material(0xf7b93e));
      tuft.position.set(0.08 - crest * 0.15, 0.72 - crest * 0.03, 0);
      tuft.rotation.z = 0.25 + crest * 0.18;
      bird.add(tuft);
    }
    const wing = sphere(bird, 0.43, 0xeaa53b, [-0.1, -0.08, 0.72], [1.0, 0.46, 0.22]);
    wing.userData.isWing = true;
    for (let feather = 0; feather < 3; feather++) {
      const detail = sphere(bird, 0.17, 0xf5b84b, [-0.42 - feather * 0.12, -0.16 - feather * 0.02, 0.77], [0.76, 0.35, 0.18]);
      detail.rotation.z = -0.22 - feather * 0.12;
    }
    const tail = new THREE.Mesh(new THREE.ConeGeometry(0.32, 0.68, 5), material(0xd88c31));
    tail.rotation.z = Math.PI / 2; tail.position.set(-0.9, 0.0, 0.0); bird.add(tail);
    const tailFeather = new THREE.Mesh(new THREE.ConeGeometry(0.18, 0.55, 5), material(0xf3b44a));
    tailFeather.rotation.z = Math.PI / 2; tailFeather.position.set(-0.94, 0.14, 0.12); bird.add(tailFeather);
    const brow = box(bird, [0.24, 0.055, 0.05], 0x6e4b32, [0.47, 0.39, 0.70]); brow.rotation.z = 0.12;
    bird.userData.wing = wing;
    bird.userData.body = body;
    return bird;
  }

  function makePipePair(gapCenter = 6, tint = 0x53b967) {
    const pair = new THREE.Group();
    pair.userData.gapCenter = gapCenter;
    const pipeMat = new THREE.MeshStandardMaterial({ color: tint, roughness: 0.22, metalness: 0.14 });
    const rimMat = new THREE.MeshStandardMaterial({ color: 0x34a853, roughness: 0.2, metalness: 0.16 });
    const pipeRadius = 0.72;
    const pipeHeight = 6.0;
    const lower = new THREE.Mesh(new THREE.CylinderGeometry(pipeRadius, pipeRadius, pipeHeight, 16), pipeMat);
    lower.position.y = (gapCenter - 2.0) - pipeHeight / 2;
    pair.add(lower);
    const lowerCap = new THREE.Mesh(new THREE.CylinderGeometry(0.96, 0.96, 0.42, 16), rimMat);
    lowerCap.position.y = gapCenter - 2.0; pair.add(lowerCap);
    const lowerBand = new THREE.Mesh(new THREE.CylinderGeometry(0.76, 0.76, 0.17, 16), material(0xa7e58d, 0.4, 0.05));
    lowerBand.position.y = gapCenter - 2.62; pair.add(lowerBand);
    const upper = new THREE.Mesh(new THREE.CylinderGeometry(pipeRadius, pipeRadius, pipeHeight, 16), pipeMat);
    upper.position.y = (gapCenter + 2.0) + pipeHeight / 2;
    pair.add(upper);
    const upperCap = new THREE.Mesh(new THREE.CylinderGeometry(0.96, 0.96, 0.42, 16), rimMat);
    upperCap.position.y = gapCenter + 2.0; pair.add(upperCap);
    const upperBand = new THREE.Mesh(new THREE.CylinderGeometry(0.76, 0.76, 0.17, 16), material(0xa7e58d, 0.4, 0.05));
    upperBand.position.y = gapCenter + 2.62; pair.add(upperBand);
    for (const y of [gapCenter - 2.0, gapCenter + 2.0]) {
      const highlight = new THREE.Mesh(new THREE.TorusGeometry(0.79, 0.035, 6, 18), material(0xd7f4c7, 0.36, 0.08));
      highlight.rotation.x = Math.PI / 2; highlight.position.y = y; pair.add(highlight);
    }
    pair.traverse(o => { if (o.isMesh) o.castShadow = true; });
    return pair;
  }

  function addBirdCloud(parent, x, y, z, scale = 1) {
    const cloud = new THREE.Group();
    sphere(cloud, 0.9, 0xffffff, [-0.7, 0, 0], [1.2, 0.68, 0.55]);
    sphere(cloud, 1.1, 0xffffff, [0, 0.24, 0], [1.3, 0.78, 0.62]);
    sphere(cloud, 0.78, 0xffffff, [0.8, 0, 0], [1.1, 0.65, 0.55]);
    cloud.position.set(x, y, z); cloud.scale.setScalar(scale); parent.add(cloud);
    return cloud;
  }

  function setTowerWorldStage(correctCount, force = false) {
    if (!scene || template !== 'tower') return;
    const progress = Math.max(0, Number(correctCount) || 0);
    const stageIndex = progress >= 8 ? 4 : progress >= 6 ? 3 : progress >= 4 ? 2 : progress >= 2 ? 1 : 0;
    scene.userData.towerWorldProgress = progress;
    if (!force && scene.userData.towerStageIndex === stageIndex) return;
    scene.userData.towerStageIndex = stageIndex;

    const lightColors = [0xb3d7ec, 0xf0bd95, 0x79c5e8, 0x263f78, 0x080e27];
    const darkColors  = [0x26384b, 0x49354b, 0x203c5b, 0x111d43, 0x050816];
    const background = (isDarkTheme() ? darkColors : lightColors)[stageIndex];
    const groundColors = [0x78906f, 0x7d8067, 0x637f86, 0x3b4d69, 0x202944];
    const darkGrounds = [0x2a4036, 0x3a3445, 0x263b50, 0x18233f, 0x11182c];
    const groundColor = (isDarkTheme() ? darkGrounds : groundColors)[stageIndex];
    const ground = scene.userData.towerGround;
    if (force || prefersReducedMotion) {
      scene.background = new THREE.Color(background);
      if (scene.fog) scene.fog.color.setHex(background);
      if (ground?.material?.color) ground.material.color.setHex(groundColor);
    } else {
      scene.userData.towerTransition = {
        started: performance.now(), duration: 1350,
        fromBackground: scene.background.clone(), toBackground: new THREE.Color(background),
        fromFog: scene.fog ? scene.fog.color.clone() : new THREE.Color(background), toFog: new THREE.Color(background),
        fromGround: ground?.material?.color ? ground.material.color.clone() : new THREE.Color(groundColor),
        toGround: new THREE.Color(groundColor)
      };
    }

    const environment = scene.userData.towerEnvironment;
    if (environment) {
      if (environment.hills) environment.hills.visible = stageIndex >= 1 && stageIndex <= 2;
      if (environment.clouds) environment.clouds.visible = stageIndex >= 2 && stageIndex <= 3;
      if (environment.stars) environment.stars.visible = stageIndex >= 3;
      if (environment.planet) environment.planet.visible = stageIndex >= 4;
    }
  }

  function buildWorldScene() {
    scene = new THREE.Scene();
    const dark = isDarkTheme();
    const lightBg = template === 'rocket' ? 0x0c1734 : (template === 'treasure' ? 0x8ecfe8 : (template === 'bird' ? 0x8bd4f5 : 0xb3d7ec));
    const darkBg = template === 'rocket' ? 0x081226 : (template === 'treasure' ? 0x132b3a : (template === 'mole' ? 0x152b24 : (template === 'bird' ? 0x162b4a : 0x15243a)));
    const bg = dark ? darkBg : lightBg;
    scene.userData.themeBackground = { light: lightBg, dark: darkBg };
    scene.background = new THREE.Color(bg);
    scene.fog = new THREE.Fog(bg, 38, 120);
    addLights(scene, THREE);
    camera = new THREE.PerspectiveCamera(48, 1, 0.1, 150);

    if (template === 'tug') {
      const grass = new THREE.Mesh(new THREE.PlaneGeometry(90, 56), material(dark ? 0x263d30 : 0x4f9465)); grass.rotation.x = -Math.PI / 2; grass.position.y = -0.1; scene.add(grass); setThemeColor(grass, 0x4f9465, 0x263d30);
      for (let i = -8; i <= 8; i++) {
        const stripe = box(scene, [0.11, 0.018, 42], i % 2 ? 0x78b47b : 0x609f6d, [i * 2.8, -0.07, 0], { cast: false });
        stripe.material.transparent = true; stripe.material.opacity = 0.38;
      }
      box(scene, [0.28, 0.025, 48], 0xf3e4bf, [0, -0.055, 0], { cast: false });
      for (const x of [-15.5, 15.5]) {
        const goal = box(scene, [0.28, 0.14, 42], x < 0 ? 0x3988cf : 0xe05b62, [x, 0.02, 0]);
        goal.material.emissive = new THREE.Color(x < 0 ? 0x103a65 : 0x6b1723); goal.material.emissiveIntensity = 0.12;
      }
      // A braided rope group stays centred and bends subtly under team tension.
      const rope = new THREE.Group();
      cylinder(rope, 0.105, 0.105, 28, 0x9d7043, [0, 0, 0], [0, 0, Math.PI / 2], 18);
      const ropeColors = [0xd6ad70, 0xb9844e, 0xe2bd82];
      for (let strand = 0; strand < 3; strand++) {
        const points = [];
        for (let step = 0; step <= 44; step++) {
          const x = -13.6 + (27.2 * step / 44);
          const phase = (step / 44) * Math.PI * 16 + strand * Math.PI * 2 / 3;
          points.push(new THREE.Vector3(x, Math.sin(phase) * 0.10, Math.cos(phase) * 0.10));
        }
        const curve = new THREE.CatmullRomCurve3(points);
        const braid = new THREE.Mesh(new THREE.TubeGeometry(curve, 120, 0.025, 5, false), material(ropeColors[strand], 0.72, 0.02));
        rope.add(braid);
      }
      const knot = new THREE.Mesh(new THREE.TorusGeometry(0.22, 0.09, 8, 20), material(0xf2d08e, 0.45, 0.15));
      knot.position.set(0, 0, 0); rope.add(knot);
      rope.position.set(0, 1.56, 0); scene.add(rope);
      const marker = new THREE.Group();
      box(marker, [0.16, 1.25, 0.14], 0xfff1c6, [0, 0.62, 0]);
      const pennant = new THREE.Mesh(new THREE.ConeGeometry(0.42, 0.7, 4), material(0xffe18a));
      pennant.position.set(0.3, 1.05, 0); pennant.rotation.z = -Math.PI / 2; marker.add(pennant);
      marker.position.set(0, 2.05, 0); scene.add(marker);
      cylinder(scene, 0.1, 0.12, 4.2, 0x2e78c8, [-15.5, 1.7, 0]);
      cylinder(scene, 0.1, 0.12, 4.2, 0xd94d59, [15.5, 1.7, 0]);
      scene.userData.rope = rope; scene.userData.marker = marker;
      camera.position.set(0, 9, 18); camera.lookAt(0, 1.4, 0);
    } else if (template === 'rocket') {
      const stars = new THREE.BufferGeometry(); const pts = [];
      for (let i = 0; i < 260; i++) pts.push((Math.random() - .5) * 105, Math.random() * 68, (Math.random() - .5) * 75 - 10);
      stars.setAttribute('position', new THREE.Float32BufferAttribute(pts, 3));
      scene.add(new THREE.Points(stars, new THREE.PointsMaterial({ color: 0xe7f0ff, size: 0.31, transparent: true, opacity: 0.94 })));
      const planet = sphere(scene, 7.8, 0x536da8, [19, 22, -30], [1.22, 0.94, 1]);
      planet.material.roughness = 0.94;
      const moon = sphere(scene, 2.1, 0xc8d8ef, [-23, 12, -24], [1, 0.9, 1]);
      const ground = new THREE.Mesh(new THREE.CylinderGeometry(34, 34, 2.2, 56), material(dark ? 0x17283a : 0x2a3e58)); ground.position.y = -1.4; scene.add(ground); setThemeColor(ground, 0x2a3e58, 0x17283a);
      const pad = new THREE.Mesh(new THREE.CylinderGeometry(13.5, 14.2, 0.36, 48), material(0x66798d, 0.42, 0.55)); pad.position.y = -0.18; scene.add(pad);
      const padRing = new THREE.Mesh(new THREE.TorusGeometry(12.8, 0.16, 8, 64), material(0xffc86f, 0.36, 0.45)); padRing.rotation.x = Math.PI / 2; padRing.position.y = 0.03; scene.add(padRing);
      // Service gantry frames the launch area without obscuring the players' rockets.
      const gantry = new THREE.Group();
      for (const x of [-10.5, 10.5]) {
        box(gantry, [0.42, 16, 0.48], 0x71859b, [x, 7.6, -2]);
        box(gantry, [0.72, 0.5, 0.7], 0xe8a64d, [x, 14.8, -2]);
        for (let y = 2; y < 14; y += 2) box(gantry, [0.48, 0.12, 4.2], 0x9aacbf, [x * 0.82, y, -2]);
      }
      box(gantry, [21.5, 0.48, 0.5], 0x8296aa, [0, 15.3, -2]);
      for (let i = 0; i < 7; i++) sphere(gantry, 0.15, i % 2 ? 0x70e0bd : 0xffc86f, [-3 + i, 14.92, 0.25], [1.2, 0.7, 0.7]);
      scene.add(gantry);
      camera.position.set(0, 10, 34); camera.userData.arcadeLookAt = new THREE.Vector3(0, 4.6, 0); camera.lookAt(camera.userData.arcadeLookAt);
    } else if (template === 'tower') {
      const ground = new THREE.Mesh(new THREE.PlaneGeometry(90, 56), material(dark ? 0x2a4036 : 0x78906f));
      ground.rotation.x = -Math.PI / 2; ground.position.y = -0.1; scene.add(ground);
      ground.userData.themeColors = { light: 0x78906f, dark: 0x2a4036 };
      scene.userData.towerGround = ground;
      box(scene, [1.0, 19, 1.0], 0x46596d, [-20, 9.5, -5]);
      box(scene, [19, 0.45, 0.45], 0xe4a94e, [-10.5, 19, -5]);
      cylinder(scene, 0.035, 0.035, 10, 0x303d4f, [-2.3, 14, -5]);

      const hills = new THREE.Group();
      for (let i = 0; i < 9; i++) {
        const hill = new THREE.Mesh(new THREE.SphereGeometry(1, 14, 10), material(i % 2 ? 0x83a879 : 0x6f966e));
        hill.scale.set(8 + (i % 3) * 2, 2.2 + (i % 2), 2.0);
        hill.position.set((i - 4) * 11, 1.3 + (i % 3) * 0.25, -22 - (i % 2) * 2);
        hills.add(hill);
      }
      scene.add(hills);
      hills.visible = false;

      const clouds = new THREE.Group();
      for (let i = 0; i < 8; i++) {
        const cloud = new THREE.Group();
        sphere(cloud, 1.5, 0xf4fbff, [-1.1, 0, 0], [1.35, 0.58, 0.55]);
        sphere(cloud, 1.9, 0xffffff, [0, 0.25, 0], [1.35, 0.72, 0.62]);
        sphere(cloud, 1.35, 0xf4fbff, [1.35, 0, 0], [1.2, 0.56, 0.56]);
        cloud.position.set((i % 4 - 1.5) * 12, 10 + (i % 3) * 2.1, -17 - Math.floor(i / 4) * 8);
        cloud.scale.setScalar(0.8 + (i % 3) * 0.12);
        clouds.add(cloud);
      }
      scene.add(clouds);

      const starGeometry = new THREE.BufferGeometry();
      const starPositions = [];
      for (let i = 0; i < 240; i++) {
        starPositions.push((Math.random() - 0.5) * 95, 5 + Math.random() * 48, -28 - Math.random() * 16);
      }
      starGeometry.setAttribute('position', new THREE.Float32BufferAttribute(starPositions, 3));
      const stars = new THREE.Points(starGeometry, new THREE.PointsMaterial({ color: 0xeaf1ff, size: 0.28, transparent: true, opacity: 0.9 }));
      scene.add(stars);

      const planet = new THREE.Group();
      sphere(planet, 4.2, 0x9a8be0, [0, 0, 0], [1, 0.88, 1]);
      sphere(planet, 1.05, 0xd8c9ff, [-1.15, 1.2, 1.1], [1.2, 0.22, 0.55]);
      const orbit = new THREE.Mesh(new THREE.TorusGeometry(5.8, 0.12, 8, 48), material(0xd5c7ff, 0.4, 0.35));
      orbit.rotation.x = 0.78; orbit.rotation.y = -0.28; planet.add(orbit);
      planet.position.set(14, 21, -31); planet.visible = false; scene.add(planet);
      clouds.visible = true; stars.visible = false;
      scene.userData.towerEnvironment = { hills, clouds, stars, planet };
      camera.position.set(0, 10, 33); camera.lookAt(0, 6, 0);
      setTowerWorldStage(0, true);
    } else if (template === 'treasure') {
      const water = new THREE.Mesh(new THREE.PlaneGeometry(120, 86), material(dark ? 0x154d63 : 0x2e83a1, 0.35, 0.1)); water.rotation.x = -Math.PI / 2; water.position.y = -0.25; scene.add(water); setThemeColor(water, 0x2e83a1, 0x154d63);
      const island = sphere(scene, 22, dark ? 0x426d49 : 0x6caa64, [0, 1.8, 0], [1.6, 0.18, 1.1]); setThemeColor(island, 0x6caa64, 0x426d49);
      for (let i = 0; i < 13; i++) addTree(scene, Math.cos(i / 13 * Math.PI * 2) * (17 + (i % 3)), Math.sin(i / 13 * Math.PI * 2) * (11 + (i % 3)), 1.25 + (i % 2) * 0.32);
      const chest = new THREE.Group();
      box(chest, [2.4, 1.25, 1.5], 0x9d5c2d, [0, 0.62, 0]);
      const lid = new THREE.Group();
      box(lid, [2.5, 0.32, 1.6], 0xe5b34f, [0, 0.16, 0]);
      lid.position.set(0, 1.28, -0.76); chest.add(lid); chest.userData.lid = lid;
      scene.add(chest); chest.position.set(0, 2.35, 6.5); chest.scale.setScalar(2.15); scene.userData.chest = chest;
      camera.position.set(0, 12.5, 23); camera.lookAt(0, 2.1, 1.5);
    } else if (template === 'mole') {
      // The interactive HTML playfield contains the six answer holes and animals.
      // Keep the 3D layer as a calm garden backdrop to avoid a second, confusing set.
      const grass = new THREE.Mesh(new THREE.PlaneGeometry(70, 44), material(dark ? 0x243d2b : 0x4f9258)); grass.rotation.x = -Math.PI / 2; grass.position.y = -0.25; scene.add(grass); setThemeColor(grass, 0x4f9258, 0x243d2b);
      for (let i = -3; i <= 3; i++) {
        const fence = box(scene, [0.18, 1.35, 0.18], dark ? 0x526f56 : 0x9a7147, [i * 5.2, 0.55, -14]);
        setThemeColor(fence, 0x9a7147, 0x526f56);
        if (i < 3) {
          const rail = box(scene, [5.1, 0.16, 0.16], dark ? 0x526f56 : 0x9a7147, [i * 5.2 + 2.6, 0.85, -14]);
          setThemeColor(rail, 0x9a7147, 0x526f56);
        }
      }
      camera.position.set(0, 15, 21); camera.lookAt(0, 0.35, 0);
    } else if (template === 'bird') {
      scene.userData.themeSkyTextures = {
        light: makeSkyTexture('#38a3f5', '#87d8ff', '#e7f8ff'),
        dark: makeSkyTexture('#0c1b36', '#1b355c', '#2b4d78', true)
      };
      scene.background = dark ? scene.userData.themeSkyTextures.dark : scene.userData.themeSkyTextures.light;
      const groundMat = new THREE.MeshStandardMaterial({ map: makeGrassTexture('#73cf78', '#5ec268'), color: dark ? 0x3b6355 : 0xffffff, roughness: 0.85 });
      const ground = new THREE.Mesh(new THREE.PlaneGeometry(110, 95), groundMat);
      ground.rotation.x = -Math.PI / 2; ground.position.y = -0.6; scene.add(ground);
      const birdClouds = [];
      for (let i = 0; i < 15; i++) birdClouds.push(addBirdCloud(scene, (i % 5 - 2) * 12, 10.5 + (i % 3) * 2, -Math.floor(i / 5) * 12 - 8, 0.78 + (i % 3) * 0.16));
      scene.userData.birdClouds = birdClouds;
      // Smooth, rounded toy-style green rolling hills instead of sharp grey pyramids.
      for (let i = 0; i < 9; i++) {
        const hillColor = i % 2 ? 0x69ca75 : 0x4db665;
        const hill = sphere(scene, 7.2 + (i % 3) * 1.4, hillColor, [(i - 4) * 9.5, -1.6, -20 - (i % 2) * 5], [1.45, 0.72 + (i % 2) * 0.18, 0.85]);
        hill.material.roughness = 0.85;
      }
      camera.position.set(0, 10, 27); camera.lookAt(0, 6, 0);
      scene.userData.pipeRows = new Map();
    }

    // Player markers / structures for each participant are created and adjusted from live state.
    scene.userData.playerObjects = new Map();
    return scene;
  }

  function updateTreasureMap(players) {
    const board = document.getElementById('arcadeTreasureBoard');
    const path = document.getElementById('arcadeTreasureRoute');
    const layer = document.getElementById('arcadeTreasureMarkers');
    if (!board || !path || !layer) return;
    const list = Array.isArray(players) ? players : [];
    const scoreMax = Math.max(5, Number(state.total || 1) * 5);
    const pathLength = path.getTotalLength();
    const active = new Set();
    const palette = ['#147fb4', '#d95b4f', '#4d9a64', '#ba8a32', '#8764bd', '#168f91', '#c05c91', '#617caa'];
    list.forEach((player, index) => {
      const key = player.is_ghost ? 'ghost' : String(Number(player.player_slot));
      active.add(key);
      let marker = treasureMarkerElements.get(key);
      if (!marker) {
        marker = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        marker.classList.add('arcade-treasure-player-marker');
        marker.dataset.playerKey = key;
        const halo = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        halo.setAttribute('r', '27'); halo.setAttribute('class', 'treasure-marker-halo');
        const disc = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        disc.setAttribute('r', '22'); disc.setAttribute('class', 'treasure-marker-disc');
        const avatar = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        avatar.setAttribute('text-anchor', 'middle'); avatar.setAttribute('dominant-baseline', 'central'); avatar.setAttribute('class', 'treasure-marker-avatar');
        const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        label.setAttribute('text-anchor', 'middle'); label.setAttribute('y', '43'); label.setAttribute('class', 'treasure-marker-label');
        marker.append(halo, disc, avatar, label);
        layer.appendChild(marker);
        treasureMarkerElements.set(key, marker);
      }
      const progress = clamp(Number(player.progress || 0) / scoreMax, 0, 1);
      // Small deterministic spacing keeps two racers visible when progress ties.
      const spacing = list.length > 1 ? (index % 2 ? 11 : -11) : 0;
      const point = path.getPointAtLength(clamp(pathLength * progress + spacing, 0, pathLength));
      marker.__qsTargetX = point.x;
      marker.__qsTargetY = point.y;
      if (!Number.isFinite(marker.__qsX)) marker.__qsX = point.x;
      if (!Number.isFinite(marker.__qsY)) marker.__qsY = point.y;
      const tint = player.is_ghost ? '#8a78d5' : palette[(Math.max(1, Number(player.player_slot || index + 1)) - 1) % palette.length];
      marker.querySelector('.treasure-marker-disc').setAttribute('fill', tint);
      marker.querySelector('.treasure-marker-avatar').textContent = player.avatar || (player.is_ghost ? '🤖' : '🧭');
      const name = String(player.is_ghost ? 'ИИ' : (player.display_name || `Игрок ${player.player_slot}`));
      marker.querySelector('.treasure-marker-label').textContent = name.length > 12 ? `${name.slice(0, 11)}…` : name;
      marker.classList.toggle('is-self', !!player.is_self);
      marker.classList.toggle('is-ghost', !!player.is_ghost);
    });
    for (const [key, marker] of treasureMarkerElements) {
      if (!active.has(key)) { marker.remove(); treasureMarkerElements.delete(key); }
    }
    if (!treasureMapAnimationFrame) {
      const animateMarkers = () => {
        let moving = false;
        for (const marker of treasureMarkerElements.values()) {
          const dx = Number(marker.__qsTargetX) - Number(marker.__qsX);
          const dy = Number(marker.__qsTargetY) - Number(marker.__qsY);
          if (Math.abs(dx) > 0.35 || Math.abs(dy) > 0.35) {
            marker.__qsX += dx * 0.18;
            marker.__qsY += dy * 0.18;
            moving = true;
          } else {
            marker.__qsX = Number(marker.__qsTargetX);
            marker.__qsY = Number(marker.__qsTargetY);
          }
          marker.setAttribute('transform', `translate(${marker.__qsX.toFixed(1)} ${marker.__qsY.toFixed(1)})`);
        }
        if (moving) treasureMapAnimationFrame = requestAnimationFrame(animateMarkers);
        else treasureMapAnimationFrame = 0;
      };
      treasureMapAnimationFrame = requestAnimationFrame(animateMarkers);
    }
    const count = document.getElementById('arcadeTreasurePlayerCount');
    if (count) count.textContent = `${list.filter(player => !player.is_ghost).length} в экспедиции`;
  }

  function triggerBirdFlight(record, correctCount = 0) {
    if (!record?.group || record.eliminated) return;
    const now = performance.now();
    const group = record.group;
    group.userData.answerMotion = {
      started: now, correct: true,
      baseY: Number(group.userData.baseY ?? group.position.y),
      baseX: Number(group.userData.baseX ?? group.position.x),
      baseZ: group.position.z, baseRotZ: group.rotation.z
    };
    record.pipeOffsetTarget = Math.max(Number(record.pipeOffsetTarget || 0), Math.max(0, Number(correctCount || 0)) * 8.5);
  }

  function triggerBirdImpact(record) {
    if (!record?.group) return;
    const now = performance.now();
    const group = record.group;
    if (now - Number(group.userData.lastImpactAt || 0) < 520) return;
    group.userData.lastImpactAt = now;
    const baseY = Number(group.userData.baseY ?? group.position.y);
    const pipe = (record.pipes?.children || []).filter(item => item.position.x >= Number(group.userData.baseX ?? -3))
      .sort((a,b) => a.position.x - b.position.x)[0];
    group.userData.answerMotion = {
      started: now,
      correct: false,
      baseY,
      targetY: pipe ? Number(pipe.userData.gapCenter || 6) - 1.2 : baseY - 1.45,
      baseX: Number(group.userData.baseX ?? group.position.x),
      baseZ: group.position.z,
      baseRotZ: 0
    };
    if (pipe) {
      record.hitPipe = pipe;
      record.hitPipeUntil = now + 650;
    }
  }

  function startRocketLaunch() {
    if (!scene || template !== 'rocket' || scene.userData.rocketLaunch) return;
    const rockets = Array.from((scene.userData.playerObjects || new Map()).values());
    if (!rockets.length) return;
    const smoke = [];
    const launchEntries = rockets.map((rocket, rocketIndex) => {
      const origin = rocket.position.clone();
      for (let puffIndex = 0; puffIndex < 5; puffIndex++) {
        const opacity = 0.34 - puffIndex * 0.025;
        const puff = new THREE.Mesh(
          new THREE.SphereGeometry(0.42 + puffIndex * 0.055, 10, 8),
          new THREE.MeshBasicMaterial({ color: 0xdce5ef, transparent: true, opacity, depthWrite: false })
        );
        puff.position.set(origin.x + ((puffIndex % 3) - 1) * 0.38, origin.y - 2.4 + puffIndex * 0.12, origin.z + ((puffIndex % 2) ? 0.18 : -0.18));
        scene.add(puff);
        smoke.push({ mesh: puff, origin: puff.position.clone(), opacity, phaseOffset: puffIndex * 0.055 + rocketIndex * 0.025 });
      }
      return { rocket, origin, baseRotation: rocket.rotation.clone(), index: rocketIndex };
    });
    const lookAt = camera?.userData.arcadeLookAt?.clone() || new THREE.Vector3(0, 4.2, 0);
    scene.userData.rocketLaunch = {
      started: performance.now(), duration: prefersReducedMotion ? 1 : 2550,
      rockets: launchEntries, smoke,
      cameraOrigin: camera?.position.clone() || new THREE.Vector3(0, 8.4, 34),
      cameraTarget: lookAt
    };
  }

  function onArcadeFinished(event) {
    const detail = event.detail || {};
    if (detail.template !== 'rocket') return;
    if (!scene) { window.__quizspaceArcadeFinished = detail; return; }
    startRocketLaunch();
  }

  function updateWorldPlayers() {
    if (!scene || isRace) return;
    const map = scene.userData.playerObjects || new Map();
    const players = state.players || [];
    const active = new Set();
    const scoreMax = Math.max(5, state.total * 5);
    if (template === 'tower') {
      const highestCorrect = players.reduce((highest, player) => Math.max(highest, Number(player.correct_count || 0)), 0);
      setTowerWorldStage(highestCorrect);
    }

    if (template === 'tug') {
      const blue = players.filter(p => !p.is_ghost && Number(p.player_slot) % 2 === 1);
      const red = players.filter(p => (!p.is_ghost && Number(p.player_slot) % 2 === 0) || p.is_ghost);
      let ropeReaction = null;
      const createTeam = (teamPlayers, side, teamColor) => {
        const columns = 8;
        teamPlayers.forEach((player, idx) => {
          const key = player.is_ghost ? 'ghost' : String(player.player_slot); active.add(key);
          let person = map.get(key);
          const isNewPerson = !person;
          if (!person) { person = createPerson(teamColor); scene.add(person); map.set(key, person); }
          const row = Math.floor(idx / columns);
          const column = idx % columns;
          const centeredColumn = column - (Math.min(columns, teamPlayers.length - row * columns) - 1) / 2;
          // Long teams are arranged in several compact rows instead of disappearing outside the camera.
          person.scale.setScalar(1.5); person.position.set(side * (1.75 + row * 0.95), 0, centeredColumn * 2.45);
          person.rotation.y = side > 0 ? Math.PI / 2 : -Math.PI / 2;
          const correctCount = Number(player.correct_count || 0);
          const wrongCount = Number(player.wrong_count || 0);
          const previousCorrect = Number(person.userData.lastCorrectCount ?? correctCount);
          const previousWrong = Number(person.userData.lastWrongCount ?? wrongCount);
          if (!isNewPerson && (correctCount > previousCorrect || wrongCount > previousWrong)) {
            const correct = correctCount > previousCorrect;
            person.userData.answerMotion = { started: performance.now(), correct, baseY: person.position.y, baseX: person.position.x, baseZ: person.position.z, baseRotZ: person.rotation.z };
            ropeReaction = { correct, slot: Number(player.player_slot) || 0 };
          }
          person.userData.lastCorrectCount = correctCount;
          person.userData.lastWrongCount = wrongCount;
        });
      };
      createTeam(blue, -1, 0x287dc8); createTeam(red, 1, 0xd64c5b);
      const blueProgress = blue.reduce((s, p) => s + Number(p.progress || 0), 0);
      const redProgress = red.reduce((s, p) => s + Number(p.progress || 0), 0);
      const pull = clamp((blueProgress - redProgress) / scoreMax, -0.42, 0.42);
      const ropeTargetX = -pull * 7;
      scene.userData.ropeTargetX = ropeTargetX;
      if (scene.userData.marker) scene.userData.marker.userData.baseX = ropeTargetX;
      if (scene.userData.rope) scene.userData.rope.userData.baseX = ropeTargetX;
      if (ropeReaction) scene.userData.ropeAnswerMotion = { started: performance.now(), correct: ropeReaction.correct, slot: ropeReaction.slot, baseX: ropeTargetX };
    } else if (template === 'rocket') {
      const columns = Math.min(5, Math.max(3, Math.ceil(Math.sqrt(players.length))));
      players.forEach((player, i) => {
        const key = player.is_ghost ? 'ghost' : String(player.player_slot); active.add(key);
        let rocket = map.get(key);
        const isNewRocket = !rocket;
        if (!rocket) { rocket = makeRocket(colorFor(player, i)); scene.add(rocket); map.set(key, rocket); }
        const progress = clamp(Number(player.progress || 0) / scoreMax, 0, 1);
        const column = i % columns;
        const row = Math.floor(i / columns);
        const x = (column - (Math.min(columns, players.length - row * columns) - 1) / 2) * 3.8;
        const z = -row * 3.2;
        rocket.scale.setScalar(1.55);
        if (!scene.userData.rocketLaunch) rocket.position.set(x, 2.5 + progress * 5.0, z);
        rocket.rotation.z = scene.userData.rocketLaunch ? rocket.rotation.z : Math.sin(performance.now() / 800 + i) * 0.045;
        rocket.userData.flame.scale.y = 0.8 + Math.sin(performance.now() / 90 + i) * 0.25;
        if (rocket.userData.windowMat) rocket.userData.windowMat.emissiveIntensity = 0.22 + progress * 0.48;
        const correctCount = Number(player.correct_count || 0);
        const wrongCount = Number(player.wrong_count || 0);
        const previousCorrect = Number(rocket.userData.lastCorrectCount ?? correctCount);
        const previousWrong = Number(rocket.userData.lastWrongCount ?? wrongCount);
        if (!isNewRocket && !scene.userData.rocketLaunch && (correctCount > previousCorrect || wrongCount > previousWrong)) {
          rocket.userData.answerMotion = { started: performance.now(), correct: correctCount > previousCorrect, baseY: rocket.position.y, baseX: rocket.position.x, baseZ: rocket.position.z, baseRotZ: rocket.rotation.z };
        }
        rocket.userData.lastCorrectCount = correctCount;
        rocket.userData.lastWrongCount = wrongCount;
      });
    } else if (template === 'tower') {
      const columns = Math.min(5, Math.max(3, Math.ceil(Math.sqrt(players.length))));
      players.forEach((player, i) => {
        const key = player.is_ghost ? 'ghost' : String(player.player_slot); active.add(key);
        let tower = map.get(key);
        const isNewTower = !tower;
        if (!tower) { tower = new THREE.Group(); tower.userData.height = 0; scene.add(tower); map.set(key, tower); }
        const height = clamp(Math.floor(Number(player.correct_count || 0)), 0, Math.max(0, Number(state.total || 30)));
        const correctCount = Number(player.correct_count || 0);
        const wrongCount = Number(player.wrong_count || 0);
        const previousCorrect = Number(tower.userData.lastCorrectCount ?? correctCount);
        const previousWrong = Number(tower.userData.lastWrongCount ?? wrongCount);
        const column = i % columns;
        const row = Math.floor(i / columns);
        const x = (column - (Math.min(columns, players.length - row * columns) - 1) / 2) * 4.2;
        const z = 5 - row * 3.4;
        const width = 2.7;
        let built = Number(tower.userData.height || 0);
        while (built < height) {
          const block = makeTowerFloor(colorFor(player, i), built);
          block.position.set(0, built * 0.74 + 0.37, 0);
          block.userData.baseY = block.position.y;
          if (built % 2) block.rotation.y = Math.PI / 2;
          tower.add(block);
          built += 1;
        }
        while (built > height) {
          const block = tower.children[tower.children.length - 1];
          if (block) {
            tower.remove(block);
            block.traverse(child => {
              if (child.geometry) child.geometry.dispose();
              if (child.material) (Array.isArray(child.material) ? child.material : [child.material]).forEach(m => m.dispose());
            });
          }
          built -= 1;
        }
        tower.userData.height = height;
        tower.position.set(x, 0, z);
        if (!isNewTower && (correctCount > previousCorrect || wrongCount > previousWrong)) {
          tower.userData.answerMotion = { started: performance.now(), correct: correctCount > previousCorrect, baseY: 0, baseX: x, baseZ: z, baseRotZ: tower.rotation.z };
        }
        tower.userData.lastCorrectCount = correctCount;
        tower.userData.lastWrongCount = wrongCount;
      });
    } else if (template === 'treasure') {
      const columns = Math.min(8, Math.max(3, Math.ceil(Math.sqrt(players.length))));
      players.forEach((player, i) => {
        const key = player.is_ghost ? 'ghost' : String(player.player_slot); active.add(key);
        let marker = map.get(key);
        if (!marker) {
          marker = new THREE.Group();
          sphere(marker, 0.82, colorFor(player, i), [0, 1.1, 0]);
          cylinder(marker, 0.12, 0.12, 1.4, 0x273b4e, [0, 0.7, 0]);
          const pennant = new THREE.Mesh(new THREE.ConeGeometry(0.52, 0.75, 4), material(colorFor(player, i)));
          pennant.position.set(0.3, 1.95, 0); pennant.rotation.z = -Math.PI / 2; marker.add(pennant);
          scene.add(marker); map.set(key, marker);
        }
        const progress = clamp(Number(player.progress || 0) / scoreMax, 0, 1);
        const column = i % columns;
        const row = Math.floor(i / columns);
        const centeredColumn = column - (Math.min(columns, players.length - row * columns) - 1) / 2;
        const x = -15 + progress * 30;
        const z = centeredColumn * 1.4 - row * 1.2;
        marker.scale.setScalar(1.55); marker.position.set(x, 0.05, z);
      });
    } else if (template === 'bird') {
      const columns = Math.min(5, Math.max(1, Math.ceil(Math.sqrt(players.length))));
      players.forEach((player, i) => {
        const key = player.is_ghost ? 'ghost' : String(player.player_slot); active.add(key);
        let record = map.get(key);
        const mistakes = Number(player.wrong_count || 0);
        const correctAnswers = Number(player.correct_count || 0);
        const isNewBird = !record;
        if (!record) {
          const group = makeBird(player.is_ghost ? 0xb8b5ff : 0xffd04f);
          scene.add(group);
          const pipes = new THREE.Group();
          const gaps = [5.8, 6.6, 5.2, 7.0];
          for (let p = 0; p < 4; p++) {
            const pair = makePipePair(gaps[(i + p) % gaps.length], p % 2 ? 0x46ad68 : 0x56bd70);
            pair.position.x = p * 8.5; pipes.add(pair);
          }
          scene.add(pipes);
          const flash = new THREE.Mesh(new THREE.SphereGeometry(0.62, 12, 8), new THREE.MeshBasicMaterial({ color: 0xff593e, transparent: true, opacity: 0 }));
          flash.position.set(0.85, 0.15, 0.7); group.add(flash);
          record = { group, pipes, flash, pipeOffset: 0, pipeOffsetTarget: 0, lives: 3, eliminated: false, lastWrongCount: mistakes, lastCorrectCount: correctAnswers };
          map.set(key, record);
        }
        const row = Math.floor(i / columns);
        const column = i % columns;
        const laneZ = (column - (Math.min(columns, players.length - row * columns) - 1) / 2) * 7.0 - row * 2.0;
        if (!isNewBird) {
          if (mistakes > Number(record.lastWrongCount || 0)) triggerBirdImpact(record);
          if (correctAnswers > Number(record.lastCorrectCount || 0)) triggerBirdFlight(record, correctAnswers);
        }
        record.lastWrongCount = mistakes;
        record.lastCorrectCount = correctAnswers;
        record.lives = Math.max(0, 3 - mistakes);
        record.eliminated = !!player.eliminated || record.lives <= 0;
        record.pipeOffsetTarget = Number(player.correct_count || 0) * 8.5;
        record.group.userData.eliminated = record.eliminated;
        record.group.userData.baseX = -3.0;
        record.group.userData.baseY = 6.0;
        if (!record.group.userData.answerMotion) {
          record.group.position.set(-3.0, 6.0 + Math.sin(performance.now() / 500 + i) * 0.035, laneZ);
          record.group.rotation.z = Math.sin(performance.now() / 500 + i) * 0.035;
        } else {
          record.group.position.z = laneZ;
        }
        record.group.scale.setScalar(1.32);
        record.pipes.position.set(0, 0, laneZ);
        record.pipes.children.forEach((pipe, pipeIndex) => {
          const lanePosition = pipeIndex * 8.5 - (record.pipeOffset || 0);
          const looped = ((lanePosition % 34) + 34) % 34;
          pipe.position.x = looped - 0.8;
        });
        if (record.eliminated && !record.group.userData.eliminationStarted) {
          record.group.userData.eliminationStarted = performance.now();
        }
      });
    } else if (template === 'mole') {
      const columns = Math.min(8, Math.max(3, Math.ceil(Math.sqrt(players.length))));
      players.forEach((player, i) => {
        const key = player.is_ghost ? 'ghost' : String(player.player_slot); active.add(key);
        let marker = map.get(key);
        if (!marker) {
          marker = new THREE.Group();
          sphere(marker, 0.48, colorFor(player, i), [0, 0.75, 0]);
          const pennant = new THREE.Mesh(new THREE.ConeGeometry(0.26, 0.48, 5), material(colorFor(player, i)));
          pennant.position.set(0.38, 1.3, 0); pennant.rotation.z = -Math.PI / 2; marker.add(pennant);
          scene.add(marker); map.set(key, marker);
        }
        const column = i % columns;
        const row = Math.floor(i / columns);
        const centeredColumn = column - (Math.min(columns, players.length - row * columns) - 1) / 2;
        marker.position.set(centeredColumn * 3.1, 0.25 + clamp(Number(player.progress || 0) / scoreMax, 0, 1) * 1.15, 18 - row * 3.0);
      });
    }
    for (const [key, object] of map) if (!active.has(key)) {
      if (template === 'bird' && object && object.group) { scene.remove(object.group); scene.remove(object.pipes); }
      else scene.remove(object);
      map.delete(key);
    }
    scene.userData.playerObjects = map;
    fitWorldCameraToRoster(players);
  }

  function resizeRenderer() {
    if (!renderer || !canvasHost) return;
    const rect = canvasHost.getBoundingClientRect();
    const width = Math.max(1, Math.floor(rect.width));
    const height = Math.max(1, Math.floor(rect.height));
    renderer.setSize(width, height, false);
    if (camera) {
      camera.aspect = width / height;
      camera.updateProjectionMatrix();
    }
  }

  function animate(now) {
    if (disposed) return;
    raf = requestAnimationFrame(animate);
    const t = now * 0.001;
    const dt = Math.min(0.05, Math.max(0, (now - (lastTime || now)) / 1000));
    lastTime = now;
    if (!renderer || !scene) return;
    const viewCount = Math.max(1, state.players.length);
    const targetFps = prefersReducedMotion ? 12 : (viewCount > 40 ? 12 : (viewCount > 18 ? 18 : (viewCount > 7 ? 24 : 30)));
    if (now - lastRenderTime < 1000 / targetFps) return;
    lastRenderTime = now;
    const targetDpr = Math.min(window.devicePixelRatio || 1, viewCount > 40 ? 0.6 : (viewCount > 18 ? 0.75 : (viewCount > 7 ? 0.95 : 1.2)));
    if (renderer && targetDpr !== lastDpr) { lastDpr = targetDpr; renderer.setPixelRatio(targetDpr); resizeRenderer(); }

    const updateMotion = (object, amplitudeY, amplitudeX = 0) => {
      const motion = object && object.userData.answerMotion;
      if (!motion) return;
      const elapsed = now - motion.started;
      const duration = motion.correct ? 760 : 620;
      const phase = Math.min(1, elapsed / duration);
      const wave = Math.sin(phase * Math.PI);
      const sign = motion.correct ? 1 : -1;
      object.position.y = motion.baseY + wave * amplitudeY * sign;
      if (amplitudeX) object.position.x = motion.baseX + wave * amplitudeX;
      object.rotation.z = (motion.baseRotZ || 0) + wave * (motion.correct ? 0.13 : 0.34);
      if (phase >= 1) {
        object.position.y = motion.baseY;
        object.position.x = motion.baseX;
        object.rotation.z = motion.baseRotZ || 0;
        delete object.userData.answerMotion;
      }
    };

    if (template === 'bird' && Array.isArray(scene.userData.birdClouds) && !prefersReducedMotion) {
      scene.userData.birdClouds.forEach((cloud, index) => {
        cloud.position.x += dt * (0.22 + (index % 3) * 0.08);
        if (cloud.position.x > 38) cloud.position.x = -38;
      });
    }

    if (template === 'race') {
      // Ease cars and the chase camera toward the latest server positions.
      // Frame-rate independent damping keeps motion smooth without changing
      // the existing track, progress values, or answer scoring.
      const followEase = 1 - Math.exp(-Math.max(0, dt) * 5.5);
      for (const car of vehicles.values()) {
        if (!car.userData.answerMotion && car.userData.raceTargetPosition) {
          car.position.lerp(car.userData.raceTargetPosition, followEase);
          if (car.userData.raceTargetRotation) car.quaternion.slerp(car.userData.raceTargetRotation, followEase);
        }
        const wheelSpeed = prefersReducedMotion ? 0.18 : (1.2 + Number(car.userData.progress || 0) * 2.8);
        (car.userData.carWheels || []).forEach(wheel => { wheel.rotation.x += dt * wheelSpeed; });
      }
      if (camera && raceCameraTarget) {
        camera.position.lerp(raceCameraTarget.position, followEase);
        camera.quaternion.slerp(raceCameraTarget.quaternion, followEase);
      }
      // Correct answers move the car forward along the ring; wrong answers
      // cause a short brake-back. The chassis stays on the road plane and the
      // camera is completely independent from answer animations.
      for (const car of vehicles.values()) {
        const motion = car.userData.answerMotion;
        if (!motion) continue;
        const phase = Math.min(1, (now - motion.started) / 720);
        const wave = Math.sin(phase * Math.PI);
        const distance = wave * (motion.correct ? 0.9 : -0.22);
        car.position.y = 0;
        car.position.x = motion.baseX + (motion.tangentX || 0) * distance;
        car.position.z = motion.baseZ + (motion.tangentZ || 0) * distance;
        if (car.userData.carBody) {
          const pulse = wave * (motion.correct ? 0.025 : 0.008);
          const base = car.userData.carBodyBaseScale || new THREE.Vector3(0.86, 0.30, 1.66);
          car.userData.carBody.scale.set(base.x * (1 + pulse), base.y, base.z * (1 + pulse * 1.4));
        }
        if (phase >= 1) {
          car.position.x = motion.baseX;
          car.position.y = 0;
          car.position.z = motion.baseZ;
          if (car.userData.carBody) {
            const base = car.userData.carBodyBaseScale || new THREE.Vector3(0.86, 0.30, 1.66);
            car.userData.carBody.scale.copy(base);
          }
          delete car.userData.answerMotion;
        }
      }
    }

    if (template === 'tug') {
      const ropeTargetX = Number(scene.userData.ropeTargetX || 0);
      if (!scene.userData.ropeAnswerMotion) {
        const ropeEase = 1 - Math.exp(-Math.max(0, dt) * 5.5);
        if (scene.userData.rope) scene.userData.rope.position.x += (ropeTargetX - scene.userData.rope.position.x) * ropeEase;
        if (scene.userData.marker) scene.userData.marker.position.x += (ropeTargetX - scene.userData.marker.position.x) * ropeEase;
      }
      const map = scene.userData.playerObjects;
      if (map) for (const person of map.values()) {
        const [a, b, legA, legB] = person.userData.limbs || [];
        const pullBreath = prefersReducedMotion ? 0 : Math.sin(t * 6);
        if (a) a.rotation.z = -1.0 + pullBreath * 0.1;
        if (b) b.rotation.z = 0.72 + Math.sin(t * 6 + 1) * (prefersReducedMotion ? 0 : 0.1);
        person.rotation.z = 0.08 + pullBreath * 0.025;
        const motion = person.userData.answerMotion;
        updateMotion(person, 0.14, motion ? (motion.correct ? 0.35 : -0.22) : 0.05);
        if (motion) {
          const kick = Math.sin(Math.min(1, (now - motion.started) / 760) * Math.PI);
          if (legA) legA.rotation.z += kick * (motion.correct ? 0.35 : -0.2);
          if (legB) legB.rotation.z -= kick * (motion.correct ? 0.28 : -0.16);
        }
      }
      const ropeMotion = scene.userData.ropeAnswerMotion;
      if (ropeMotion) {
        const phase = Math.min(1, (now - ropeMotion.started) / 820);
        const wave = Math.sin(phase * Math.PI);
        const blue = ropeMotion.slot % 2 === 1;
        const pullSign = (blue ? -1 : 1) * (ropeMotion.correct ? 1 : -0.55);
        if (scene.userData.rope) { scene.userData.rope.position.y = 1.56 + wave * 0.22; scene.userData.rope.position.x = ropeMotion.baseX + wave * pullSign * 1.35; }
        if (scene.userData.marker) { scene.userData.marker.rotation.z = wave * pullSign * 0.2; scene.userData.marker.position.x = (scene.userData.marker.userData.baseX || 0) + wave * pullSign * 1.35; }
        if (phase >= 1) {
          if (scene.userData.rope) { scene.userData.rope.position.y = 1.56; scene.userData.rope.position.x = ropeMotion.baseX; }
          if (scene.userData.marker) { scene.userData.marker.rotation.z = 0; scene.userData.marker.position.x = scene.userData.marker.userData.baseX || 0; }
          delete scene.userData.ropeAnswerMotion;
        }
      }
    }

    if (template === 'rocket') {
      const map = scene.userData.playerObjects;
      if (map) for (const rocket of map.values()) {
        if (!scene.userData.rocketLaunch) rocket.rotation.z = Math.sin(t * 1.2) * 0.035;
        updateMotion(rocket, rocket.userData.answerMotion?.correct ? 0.85 : 0.35, rocket.userData.answerMotion ? (rocket.userData.answerMotion.correct ? 0.18 : -0.1) : 0);
        if (rocket.userData.flame) {
          const motion = rocket.userData.answerMotion;
          const launchBoost = scene.userData.rocketLaunch ? 0.95 : 0;
          const power = 0.82 + (prefersReducedMotion ? 0.04 : Math.sin(now / 90) * 0.18) + (motion ? Math.max(0, 1 - (now - motion.started) / 760) * (motion.correct ? 0.92 : 0.08) : 0) + launchBoost;
          rocket.userData.flame.scale.y = power;
          if (rocket.userData.innerFlame) rocket.userData.innerFlame.scale.y = power * 0.88;
          if (rocket.userData.flameGlow) rocket.userData.flameGlow.material.opacity = 0.18 + power * 0.12;
        }
      }
      const launch = scene.userData.rocketLaunch;
      if (launch) {
        const phase = Math.min(1, (now - launch.started) / launch.duration);
        const eased = phase * phase * (3 - 2 * phase);
        launch.rockets.forEach(({ rocket, origin, baseRotation, index }) => {
          rocket.position.set(origin.x, origin.y + eased * (prefersReducedMotion ? 8 : 12), origin.z);
          rocket.rotation.set(baseRotation.x, baseRotation.y, baseRotation.z + Math.sin(phase * Math.PI) * 0.035 * (index % 2 ? -1 : 1));
        });
        launch.smoke.forEach(puff => {
          const puffPhase = clamp((phase - puff.phaseOffset) / Math.max(0.001, 1 - puff.phaseOffset), 0, 1);
          puff.mesh.position.y = puff.origin.y + puffPhase * 4.0;
          puff.mesh.scale.setScalar(1 + puffPhase * 1.45);
          puff.mesh.material.opacity = puff.opacity * (1 - puffPhase);
          puff.mesh.visible = puff.mesh.material.opacity > 0.015;
        });
        if (camera) {
          camera.position.copy(launch.cameraOrigin).add(new THREE.Vector3(0, eased * 8.2, 0));
          camera.lookAt(launch.cameraTarget.x, launch.cameraTarget.y + eased * 8.2, launch.cameraTarget.z);
        }
      }
    }

    if (template === 'tower') {
      const transition = scene.userData.towerTransition;
      if (transition) {
        const phase = Math.min(1, (now - transition.started) / transition.duration);
        const eased = phase * phase * (3 - 2 * phase);
        scene.background.copy(transition.fromBackground).lerp(transition.toBackground, eased);
        if (scene.fog) scene.fog.color.copy(transition.fromFog).lerp(transition.toFog, eased);
        if (scene.userData.towerGround?.material?.color) scene.userData.towerGround.material.color.copy(transition.fromGround).lerp(transition.toGround, eased);
        if (phase >= 1) delete scene.userData.towerTransition;
      }
      const map = scene.userData.playerObjects;
      if (map) for (const tower of map.values()) {
        for (const floor of tower.children) {
          if (floor.userData.spawnedAt) {
            const phase = Math.min(1, (now - floor.userData.spawnedAt) / (prefersReducedMotion ? 1 : 560));
            const eased = 1 - Math.pow(1 - phase, 3);
            floor.scale.y = Math.max(0.06, eased);
            floor.position.y = Number(floor.userData.baseY || floor.position.y) + (1 - eased) * 0.52;
            if (phase >= 1) { floor.scale.y = 1; floor.position.y = Number(floor.userData.baseY || floor.position.y); delete floor.userData.spawnedAt; }
          }
        }
        const motion = tower.userData.answerMotion;
        if (motion) {
          const phase = Math.min(1, (now - motion.started) / 720);
          const wave = Math.sin(phase * Math.PI);
          tower.position.y = wave * (motion.correct ? 0.72 : -0.25);
          const top = tower.children[tower.children.length - 1];
          if (top) top.rotation.z = wave * (motion.correct ? 0.16 : -0.18);
          if (phase >= 1) { tower.position.y = 0; if (top) top.rotation.z = 0; delete tower.userData.answerMotion; }
        }
      }
    }

    if (template === 'treasure') {
      const map = scene.userData.playerObjects;
      if (map) for (const marker of map.values()) updateMotion(marker, 1.0, marker.userData.answerMotion?.correct ? 1.2 : -0.35);
      const chest = scene.userData.chest;
      if (chest && chest.userData.lid) {
        const open = Number(chest.userData.openUntil || 0) > now;
        const target = open ? -1.05 : 0;
        chest.userData.lid.rotation.x += (target - chest.userData.lid.rotation.x) * Math.min(1, dt * 6);
      }
    }

    if (template === 'bird') {
      const map = scene.userData.playerObjects;
      if (map) for (const record of map.values()) {
        const group = record.group;
        if (!group) continue;
        const wing = group.userData.wing;
        const motion = group.userData.answerMotion;
        if (wing) wing.rotation.z = group.userData.eliminated ? 0.12 : (prefersReducedMotion ? 0.12 : Math.sin(t * 11) * 0.58);
        if (motion) {
          const phase = Math.min(1, (now - motion.started) / (motion.correct ? 620 : 720));
          const wave = Math.sin(phase * Math.PI);
          if (motion.correct) {
            // A correct answer makes the bird fly through the gap while the next pipe slides in.
            group.position.x = motion.baseX + wave * 3.0;
            group.position.y = motion.baseY + wave * 0.65;
            group.rotation.z = wave * 0.08;
            if (record.flash) record.flash.material.opacity = 0;
          } else {
            // Wrong answer: the bird visibly strikes the pipe, flashes, loses altitude and recovers.
            group.position.x = motion.baseX + wave * 2.1;
            group.position.y = motion.baseY + (Number(motion.targetY ?? (motion.baseY - 1.45)) - motion.baseY) * wave;
            group.rotation.z = -wave * 0.72;
            if (record.flash) { record.flash.material.opacity = 0.9 * wave; record.flash.scale.setScalar(0.35 + wave * 0.9); }
          }
          if (phase >= 1) {
            group.position.x = motion.baseX;
            group.position.y = motion.baseY;
            group.rotation.z = 0;
            if (record.flash) record.flash.material.opacity = 0;
            delete group.userData.answerMotion;
          }
        } else if (group.userData.eliminated) {
          const elapsed = now - Number(group.userData.eliminationStarted || now);
          group.position.y = Math.max(-4, 6 - elapsed / 360);
          group.rotation.z = Math.min(1.5, elapsed / 550);
        } else {
          group.position.x = Number(group.userData.baseX ?? -3);
          group.position.y = Number(group.userData.baseY ?? 6) + Math.sin(t * 5.4) * 0.16;
          group.rotation.z = Math.sin(t * 4.5) * 0.025;
        }
        if (record.hitPipe) {
          if (now < Number(record.hitPipeUntil || 0)) {
            const left = Number(record.hitPipeUntil) - now;
            record.hitPipe.rotation.z = Math.sin(now / 28) * 0.035 * Math.min(1, left / 180);
          } else {
            record.hitPipe.rotation.z = 0;
            record.hitPipe = null;
          }
        }
        const targetOffset = Number(record.pipeOffsetTarget || 0);
        record.pipeOffset += (targetOffset - record.pipeOffset) * Math.min(1, dt * 4.8);
        record.pipes.children.forEach((pipe, pipeIndex) => {
          const lanePosition = pipeIndex * 8.5 - record.pipeOffset;
          const looped = ((lanePosition % 34) + 34) % 34;
          pipe.position.x = looped - 0.8;
        });
      }
    }
    renderer.render(scene, camera);
  }

  function onArcadeAnswer(event) {
    const detail = event.detail || {};
    if (detail.template !== template) return;
    const now = performance.now();
    if (template === 'treasure') {
      const board = document.getElementById('arcadeTreasureBoard');
      const chest = document.getElementById('arcadeTreasureChest');
      if (board) {
        board.classList.remove('is-answer-correct', 'is-answer-wrong');
        void board.offsetWidth;
        board.classList.add(detail.correct ? 'is-answer-correct' : 'is-answer-wrong');
      }
      if (chest && detail.correct) {
        chest.classList.add('is-unlocked');
        window.setTimeout(() => chest.classList.remove('is-unlocked'), 1400);
      }
      return;
    }
    // Preserve the event if the Three.js module/CDN is still loading.
    if (!scene) { queuedAnswerDetail = detail; return; }
    const key = Number(detail.player_slot) > 0 ? String(Number(detail.player_slot)) : 'ghost';
    const map = isRace ? vehicles : scene.userData.playerObjects;
    let object = map && map.get(key);
    if (template === 'mole') {
      const animals = scene.userData.animals || [];
      const selected = animals[Number(detail.optionIndex) % Math.max(1, animals.length)];
      if (selected) {
        selected.userData.hitUntil = now + 850;
        selected.userData.hitCorrect = !!detail.correct;
        selected.userData.answerMotion = { started: now, correct: !!detail.correct, baseY: selected.position.y };
      }
      return;
    }
    if (template === 'bird' && object) {
      if (detail.correct) {
        triggerBirdFlight(object, Number(detail.correct_count || 0));
        object.lastCorrectCount = Math.max(Number(object.lastCorrectCount || 0), Number(detail.correct_count || 0));
      } else {
        triggerBirdImpact(object);
        object.lastWrongCount = Math.max(Number(object.lastWrongCount || 0), Number(detail.wrong_count || (3 - Number(detail.lives ?? 2))));
      }
      return;
    }
    if (object?.userData) {
      object.userData.lastCorrectCount = Math.max(Number(object.userData.lastCorrectCount || 0), Number(detail.correct_count || 0));
      object.userData.lastWrongCount = Math.max(Number(object.userData.lastWrongCount || 0), Number(detail.wrong_count || 0));
    }
    if (object) object.userData.answerMotion = {
      started: now, correct: !!detail.correct,
      baseY: object.position.y, baseX: object.position.x,
      baseZ: object.position.z, baseRotZ: object.rotation.z,
      tangentX: object.userData.trackTangent?.x || 0,
      tangentZ: object.userData.trackTangent?.z || 0
    };
    if (template === 'tug') {
      scene.userData.ropeAnswerMotion = { started: now, correct: !!detail.correct, slot: Number(detail.player_slot) || 0, baseX: scene.userData.rope ? (scene.userData.rope.userData.baseX ?? scene.userData.rope.position.x) : 0 };
    }
    if (template === 'treasure' && detail.correct && scene.userData.chest) {
      scene.userData.chest.userData.openUntil = now + 1100;
    }
  }

  function onArcadeState(event) {
    const detail = event.detail || {};
    if (detail.template !== template) return;
    state.players = Array.isArray(detail.players) ? detail.players : [];
    state.total = Number(detail.total || state.total || 1);
    state.currentIndex = Number(detail.currentIndex ?? state.currentIndex);
    if (template === 'treasure') updateTreasureMap(state.players);
    else if (isRace) updateRacePlayers();
    else updateWorldPlayers();
  }

  async function init() {
    const host = stage || lanes;
    if (!host) return;
    if (template === 'treasure') {
      // The treasure hunt is an intentionally fixed illustrated map. Tokens
      // follow one real SVG trail and never bob, jump or disappear off-camera.
      duel.classList.add('arcade-treasure-ready');
      if (window.__quizspaceArcadeState) onArcadeState({ detail: window.__quizspaceArcadeState });
      else updateTreasureMap(state.players);
      return;
    }
    try {
      THREE = await import('https://cdn.jsdelivr.net/npm/three@0.187.0/build/three.module.js');
      if (isRace) {
        buildRaceScene();
        createRenderer(host);
      } else {
        buildWorldScene();
        createRenderer(host);
      }
      // The classic multiplayer script may have completed its first poll before
      // this module was downloaded. Rehydrate the current room state explicitly.
      if (window.__quizspaceArcadeState) onArcadeState({ detail: window.__quizspaceArcadeState });
      else if (isRace) updateRacePlayers();
      else updateWorldPlayers();
      duel.classList.add('arcade-three-ready');
      if (queuedAnswerDetail) {
        onArcadeAnswer({ detail: queuedAnswerDetail });
        if (window.__quizspaceLastArcadeAnswer === queuedAnswerDetail) delete window.__quizspaceLastArcadeAnswer;
        queuedAnswerDetail = null;
      }
      if (window.__quizspaceLastArcadeAnswer) {
        onArcadeAnswer({ detail: window.__quizspaceLastArcadeAnswer });
        delete window.__quizspaceLastArcadeAnswer;
      }
      if (window.__quizspaceArcadeFinished) onArcadeFinished({ detail: window.__quizspaceArcadeFinished });
      window.addEventListener('resize', resizeRenderer, { passive: true });
      if ('MutationObserver' in window) {
        const themeObserver = new MutationObserver(() => {
          if (!scene) return;
          applySceneTheme();
        });
        themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
      }
      if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(() => resizeRenderer());
        observer.observe(host);
      }
      resizeRenderer();
      raf = requestAnimationFrame(animate);
    } catch (error) {
      console.warn('[QuizSpace Arcade] 3D renderer unavailable; keeping accessible fallback.', error);
      message('3D-сцена недоступна на этом устройстве. Включён облегчённый режим.');
    }
  }

  window.addEventListener('beforeunload', () => {
    disposed = true;
    if (raf) cancelAnimationFrame(raf);
    if (renderer) { renderer.dispose(); renderer.domElement.remove(); }
    window.removeEventListener('quizspace:arcade-state', onArcadeState);
    window.removeEventListener('quizspace:arcade-answer', onArcadeAnswer);
    window.removeEventListener('quizspace:arcade-finished', onArcadeFinished);
  }, { once: true });

  // Listen before the asynchronous Three.js import. The first poll can finish
  // before the CDN module arrives, so attaching listeners inside init() loses it.
  window.addEventListener('quizspace:arcade-state', onArcadeState);
  window.addEventListener('quizspace:arcade-answer', onArcadeAnswer);
  window.addEventListener('quizspace:arcade-finished', onArcadeFinished);
  init();
})();
