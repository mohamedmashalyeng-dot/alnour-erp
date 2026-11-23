// Real-time 3D sunglasses thrown over the home-page hero (three.js, loaded only on the home page).
// Normal speed while tumbling through the air; slow motion only while the lenses show the offer.
import {
    ACESFilmicToneMapping, AmbientLight, CanvasTexture, CatmullRomCurve3, Color, DirectionalLight, DoubleSide, FrontSide, Group, Mesh,
    MeshBasicMaterial, MeshPhysicalMaterial, MeshStandardMaterial, PerspectiveCamera, PlaneGeometry, PMREMGenerator, Scene,
    SphereGeometry, SRGBColorSpace, TorusGeometry, TubeGeometry, Vector3, WebGLRenderer,
} from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';

const LENS_R = 1;          // lens radius
const LENS_X = 1.25;       // lens centre offset from the middle
const BULGE_R = 3.2;       // radius of the sphere the curved lens is cut from

const ease = {
    outCubic: (t) => 1 - (1 - t) ** 3,
    outQuint: (t) => 1 - (1 - t) ** 5,
    inCubic: (t) => t ** 3,
    inOut: (t) => (t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2),
};
const clamp01 = (t) => Math.min(1, Math.max(0, t));
const seg = (t, a, b) => clamp01((t - a) / (b - a));

/** Height of the curved lens surface above the rim plane at (x, y) in lens-local coordinates. */
const bulge = (x, y) => Math.sqrt(Math.max(0, BULGE_R ** 2 - x * x - y * y)) - Math.sqrt(BULGE_R ** 2 - LENS_R ** 2);

function curvedDisc(radius, segments) {
    const g = new PlaneGeometry(radius * 2, radius * 2, segments, segments);
    const p = g.attributes.position;
    for (let i = 0; i < p.count; i++) p.setZ(i, bulge(p.getX(i), p.getY(i)));
    g.computeVertexNormals();
    return g;
}

function textTexture(lines, { big = false } = {}) {
    const c = document.createElement('canvas');
    c.width = c.height = 1024;
    const ctx = c.getContext('2d');
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    const size = big ? 330 : lines.length > 1 ? 190 : 210;
    ctx.font = `800 ${size}px Cairo, system-ui, sans-serif`;
    const lineH = size * 1.0;
    const top = 512 - ((lines.length - 1) * lineH) / 2 + (big ? 20 : 10);
    lines.forEach((line, i) => {
        // shrink long words to fit inside the round lens
        const w = ctx.measureText(line).width;
        const s = Math.min(1, 760 / w);
        ctx.save();
        ctx.translate(512, top + i * lineH);
        ctx.scale(s, s);
        const grad = ctx.createLinearGradient(0, -size / 2, 0, size / 2);
        if (big || i === lines.length - 1) {
            grad.addColorStop(0, '#ffffff'); grad.addColorStop(0.45, '#ffb57c'); grad.addColorStop(1, '#fe801f');
        } else {
            grad.addColorStop(0, '#ffffff'); grad.addColorStop(1, '#ffe8d4');
        }
        ctx.shadowColor = 'rgba(254,128,31,0.95)';
        ctx.shadowBlur = 40;
        ctx.fillStyle = grad;
        ctx.fillText(line, 0, 0);
        ctx.shadowBlur = 0;
        ctx.fillText(line, 0, 0);
        ctx.restore();
    });
    // keep the text inside the round lens
    ctx.globalCompositeOperation = 'destination-in';
    const mask = ctx.createRadialGradient(512, 512, 380, 512, 512, 500);
    mask.addColorStop(0, '#000'); mask.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = mask;
    ctx.fillRect(0, 0, 1024, 1024);
    const t = new CanvasTexture(c);
    t.colorSpace = SRGBColorSpace;
    t.anisotropy = 8;
    return t;
}

function tube(points, radius, material, closed = false) {
    return new Mesh(new TubeGeometry(new CatmullRomCurve3(points.map((p) => new Vector3(...p))), 64, radius, 16, closed), material);
}

function buildGlasses(leftLines, rightLines) {
    const g = new Group();
    const metal = new MeshStandardMaterial({ color: 0x17181b, metalness: 1, roughness: 0.28, envMapIntensity: 1.4 });
    const acetate = new MeshPhysicalMaterial({ color: 0x0a0a0b, roughness: 0.35, clearcoat: 1, clearcoatRoughness: 0.15 });
    const glass = new MeshPhysicalMaterial({
        color: 0x111316, metalness: 0, roughness: 0.04, transparent: true, opacity: 0.9,
        clearcoat: 1, clearcoatRoughness: 0.02, envMapIntensity: 2.2, side: DoubleSide,
    });
    const pad = new MeshPhysicalMaterial({ color: 0xffffff, roughness: 0.1, transparent: true, opacity: 0.35 });

    const decals = [];
    [[-LENS_X, leftLines, false], [LENS_X, rightLines, true]].forEach(([x, lines, big]) => {
        const rim = new Mesh(new TorusGeometry(LENS_R, 0.055, 24, 160), metal);
        rim.position.x = x;
        g.add(rim);

        const lens = new Mesh(curvedDisc(LENS_R * 0.985, 48), glass);
        lens.position.x = x;
        // trim the square plane to a disc with an alpha-free trick: scale z only where inside the circle
        const p = lens.geometry.attributes.position;
        for (let i = 0; i < p.count; i++) {
            const r = Math.hypot(p.getX(i), p.getY(i));
            if (r > LENS_R * 0.985) { const k = (LENS_R * 0.985) / r; p.setXYZ(i, p.getX(i) * k, p.getY(i) * k, 0); }
        }
        lens.geometry.computeVertexNormals();
        lens.renderOrder = 1;
        g.add(lens);

        // Offer text printed on the outside of the glass: visible only from the front (FrontSide), so it
        // turns into view with the lens.
        const decal = new Mesh(curvedDisc(LENS_R * 0.95, 48), new MeshBasicMaterial({
            map: textTexture(lines, { big }), transparent: true, opacity: 0, depthWrite: false, side: FrontSide, toneMapped: false,
        }));
        decal.position.set(x, 0, 0.004);
        decal.renderOrder = 2;
        g.add(decal);
        decals.push(decal.material);

        // end piece + temple (arm) going back, then curving down behind the ear
        const s = Math.sign(x);
        const ex = x + s * LENS_R * 0.98;
        g.add(tube([[ex - s * 0.05, 0.32, 0], [ex + s * 0.12, 0.34, -0.08], [ex + s * 0.16, 0.34, -0.3]], 0.05, metal));
        // temples fully open and splayed slightly outwards, like a pair someone just took off
        g.add(tube([[ex + s * 0.16, 0.34, -0.3], [ex + s * 0.34, 0.33, -1.6], [ex + s * 0.5, 0.3, -2.9], [ex + s * 0.48, 0.05, -3.45], [ex + s * 0.44, -0.35, -3.7]], 0.04, metal));
        g.add(tube([[ex + s * 0.48, 0.31, -2.6], [ex + s * 0.5, 0.22, -3.2], [ex + s * 0.47, -0.05, -3.55], [ex + s * 0.44, -0.38, -3.72]], 0.075, acetate));

        // nose pad on a little arm
        const px = x - s * 0.62;
        g.add(tube([[x - s * 0.82, -0.05, -0.02], [px, -0.18, -0.2], [px + s * 0.02, -0.3, -0.3]], 0.018, metal));
        const padMesh = new Mesh(new SphereGeometry(0.13, 24, 16), pad);
        padMesh.scale.set(0.45, 1, 0.75);
        padMesh.position.set(px + s * 0.04, -0.38, -0.32);
        g.add(padMesh);
    });

    // double bridge, typical of round metal sunglasses
    const inner = LENS_X - LENS_R * 0.99;
    g.add(tube([[-inner, 0.42, 0], [0, 0.6, 0.06], [inner, 0.42, 0]], 0.045, metal));
    g.add(tube([[-inner - 0.12, 0.78, 0], [0, 0.86, 0.04], [inner + 0.12, 0.78, 0]], 0.03, metal));

    return { group: g, decals };
}

/**
 * Mount the thrown-glasses scene over `host` (the hero section).
 *
 * The pair is tossed from the bottom-left, flies over the hero in an arc while tumbling at normal speed,
 * and time slows down (bullet-time) only while the lenses face the camera with the offer text, right
 * over `target` (the hero's visual box). Then normal speed again until it leaves on the right.
 */
export async function mount(container, { left = 'BLACK FRIDAY', right = '20%', reducedMotion = false, target = null } = {}) {
    try { await document.fonts?.load('800 100px Cairo'); } catch {}

    const renderer = new WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.toneMapping = ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.1;
    renderer.outputColorSpace = SRGBColorSpace;
    container.appendChild(renderer.domElement);

    const scene = new Scene();
    const pmrem = new PMREMGenerator(renderer);
    scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;

    const CAM_Z = 14;
    const camera = new PerspectiveCamera(30, 1, 0.1, 100);
    camera.position.set(0, 0, CAM_Z);

    scene.add(new AmbientLight(0xffffff, 0.35));
    const key = new DirectionalLight(0xffffff, 2.4); key.position.set(3, 5, 6); scene.add(key);
    const rim = new DirectionalLight(new Color('#fe801f'), 3.2); rim.position.set(-4, 2, -5); scene.add(rim);
    const fill = new DirectionalLight(new Color('#8fb4ff'), 0.8); fill.position.set(-5, -2, 4); scene.add(fill);

    const { group, decals } = buildGlasses(left.trim().split(/\s+/).slice(0, 3), [right.trim()]);
    const rig = new Group();          // position + scale along the throw
    const pivot = new Group();        // tumbles around the middle of the glasses, not the lens plane
    group.position.z = 1.7;
    pivot.position.z = -1.7;
    pivot.add(group);
    rig.add(pivot);
    scene.add(rig);

    // ---- timing: real time → flight progress, with a bullet-time plateau ----
    const FLIGHT = 5.0;               // seconds on screen
    const CYCLE = 9.0;                // flight + pause before the next throw
    const SLOW = 0.07;                // speed during the slow-motion moment (≈14× slower)
    const smooth = (a, b, t) => { const x = clamp01((t - a) / (b - a)); return x * x * (3 - 2 * x); };
    const slowness = (t) => smooth(1.0, 1.45, t) * (1 - smooth(3.45, 3.9, t));   // 1 inside the slow-mo window
    const N = 1000;
    const table = new Float32Array(N + 1);
    for (let i = 1; i <= N; i++) {
        const t = (i / N) * FLIGHT;
        table[i] = table[i - 1] + (1 - (1 - SLOW) * slowness(t)) * (FLIGHT / N);
    }
    for (let i = 1; i <= N; i++) table[i] /= table[N];
    const progress = (t) => table[Math.round(clamp01(t / FLIGHT) * N)];
    const TAU_MID = progress(2.45);   // middle of the slow-mo window: lenses face the camera here

    // ---- layout: where the slow-mo moment happens (over the hero's visual box) ----
    const Z_PEAK = 2.2;               // the pair comes towards the camera at the top of the arc
    const view = { w: 1, h: 1, peakX: 0, peakY: 0, scale: 1 };
    const halfH = (z) => Math.tan((camera.fov * Math.PI) / 360) * (CAM_Z - z);
    const resize = () => {
        view.w = container.clientWidth || 1;
        view.h = container.clientHeight || 1;
        renderer.setSize(view.w, view.h, false);
        camera.aspect = view.w / view.h;
        camera.updateProjectionMatrix();
        const hh = halfH(Z_PEAK);
        const hw = hh * camera.aspect;
        let box = { cx: view.w * 0.5, cy: view.h * 0.5, w: view.w * 0.5 };
        if (target) {
            const r = target.getBoundingClientRect();
            const c = container.getBoundingClientRect();
            box = { cx: r.left - c.left + r.width / 2, cy: r.top - c.top + r.height / 2, w: r.width };
        }
        view.peakX = ((box.cx / view.w) * 2 - 1) * hw;
        view.peakY = -((box.cy / view.h) * 2 - 1) * hh;
        // the front of the pair is ~5 units wide: fill the box at the peak
        view.scale = Math.min(1.6, ((box.w / view.w) * 2 * hw) / 5);
    };
    new ResizeObserver(resize).observe(container);
    if (target) new ResizeObserver(resize).observe(target);
    resize();

    const pose = (t) => {
        if (t > FLIGHT) return null;
        const tau = progress(t);
        const d = tau - TAU_MID;                           // <0 before the moment, >0 after
        const calm = slowness(t);                          // 1 during slow motion
        const hwStart = halfH(0) * camera.aspect;
        const xStart = -hwStart - 5;
        const xEnd = hwStart + 5;
        // horizontal: constant throw speed on each side of the moment (velocity change hides in the slow-mo)
        const x = d < 0 ? view.peakX + (d / TAU_MID) * (view.peakX - xStart) : view.peakX + (d / (1 - TAU_MID)) * (xEnd - view.peakX);
        // vertical: a ballistic arc whose top is the slow-mo moment
        const y = view.peakY - 9 * d * d;
        const z = Z_PEAK * (1 - Math.min(1, (d / 0.5) ** 2));
        // tumbling like a thrown object: fast spin around Y plus wobble on X/Z, quietened during slow-mo
        const wobble = 1 - calm;
        const ry = 2 * Math.PI * 2.3 * d;
        const rx = 0.1 + 0.55 * Math.sin(2 * Math.PI * 1.1 * d) * wobble;
        const rz = -0.6 * Math.sin(2 * Math.PI * 0.9 * d) * wobble - 0.08 * d;
        return { x, y, z, rx, ry, rz, text: calm };
    };

    const apply = (p) => {
        rig.visible = !!p;
        if (!p) return;
        rig.position.set(p.x, p.y, p.z);
        rig.scale.setScalar(view.scale);
        pivot.rotation.set(p.rx, p.ry, p.rz);
        decals.forEach((m) => { m.opacity = p.text; });
    };

    if (reducedMotion) {
        apply({ x: view.peakX, y: view.peakY, z: Z_PEAK, rx: 0.1, ry: -0.2, rz: 0, text: 1 });
        renderer.render(scene, camera);
        return;
    }

    const DELAY = 0.8;                // first throw shortly after the page shows
    let visible = false;
    let raf = 0;
    let start = performance.now() + DELAY * 1000;
    let pausedAt = 0;
    let frozen = null;
    const frame = (now) => {
        const elapsed = (now - start) / 1000;
        const t = frozen ?? (elapsed < 0 ? CYCLE : elapsed % CYCLE);
        apply(pose(t));
        renderer.render(scene, camera);
        raf = visible ? requestAnimationFrame(frame) : 0;
    };
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        if (visible && !raf) {
            if (pausedAt) { start += performance.now() - pausedAt; pausedAt = 0; }
            raf = requestAnimationFrame(frame);
        } else if (!visible) {
            pausedAt = performance.now();
        }
    }, { threshold: 0.05 }).observe(container);

    // deterministic pose for screenshots / tests
    container.__glassesAt = (t) => { frozen = t; apply(pose(t)); renderer.render(scene, camera); };
}
