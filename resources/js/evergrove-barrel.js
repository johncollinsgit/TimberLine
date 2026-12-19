import * as T from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
const DOOR_OPEN_ANGLE = (-105 * Math.PI) / 180,
    LIFT_TRAVEL = 0.82;

const duration = 10000;
// Ease the very beginning and end of the travel. The full stroke lasts exactly ten seconds.
function travel(t, ramp) {
    if (t < ramp) return (t * t) / (2 * ramp * (1 - ramp));
    if (t > 1 - ramp) return 1 - (1 - t) ** 2 / (2 * ramp * (1 - ramp));
    return (t - ramp / 2) / (1 - ramp);
}
function freeModel(object) {
    const disposed = new Set();
    object.traverse((o) => {
        if (!o.isMesh) return;
        o.geometry.dispose();
        for (const mat of Array.isArray(o.material) ? o.material : [o.material]) {
            if (disposed.has(mat)) continue;
            for (const tex of Object.values(mat)) {
                if (!tex?.isTexture || disposed.has(tex)) continue;
                tex.dispose();
                tex.image?.close?.();
                disposed.add(tex);
            }
            mat.dispose();
            disposed.add(mat);
        }
    });
}
export function mountBarrel(root, showPhoto) {
    const stage = root.querySelector('.barrel-stage'),
        doorButton = root.querySelector('[data-door]'),
        liftButton = root.querySelector('[data-lift]');
    const status = root.querySelector('[role=status]');
    let disposed = false,
        renderer,
        controls,
        environment,
        resize,
        model,
        anim = 0,
        shadow;
    function destroy() {
        if (disposed) return;
        disposed = true;
        cancelAnimationFrame(anim);
        resize?.disconnect();
        controls?.dispose();
        if (model) freeModel(model);
        if (shadow) freeModel(shadow);
        environment?.dispose();
        renderer?.dispose();
        renderer?.forceContextLoss();
    }
    function fallback(error) {
        if (disposed) return;
        console.warn('Barrel preview unavailable', error);
        destroy();
        root.classList.remove('ready');
        root.classList.add('unavailable');
        showPhoto(root);
    }
    async function setup() {
        const gltf = await new GLTFLoader().loadAsync('/brand/evergrove-site/barrel.glb');
        if (disposed) {
            freeModel(gltf.scene);
            return;
        }
        model = gltf.scene;
        const lift = model.getObjectByName('cbc_lift_root'),
            door = model.getObjectByName('cbc_door_root');
        if (!door || !lift) throw Error('Missing barrel parts');
        renderer = new T.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'low-power' });
        const canvas = renderer.domElement;
        canvas.setAttribute('role', 'img');
        canvas.setAttribute(
            'aria-label',
            'Convertible Lift Barrel Bar in 3D. Drag to rotate or use the arrow keys. Pinch or scroll to zoom.',
        );
        canvas.tabIndex = 0;
        canvas.addEventListener('webglcontextlost', fallback);
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        renderer.toneMapping = T.NeutralToneMapping;
        renderer.toneMappingExposure = 1.03;
        renderer.transmissionResolutionScale = 0.55;
        const scene = new T.Scene(),
            camera = new T.PerspectiveCamera(34, 1, 0.04, 30);
        const assembly = new T.Group();
        scene.add(assembly);
        assembly.add(model);
        camera.position.set(0.37, 0.27, 1).normalize().multiplyScalar(2.45);
        controls = new OrbitControls(camera, canvas);
        controls.enablePan = false;
        controls.minDistance = 1.35;
        controls.maxDistance = 5;
        controls.minPolarAngle = 0.15;
        controls.maxPolarAngle = Math.PI * 0.49;
        controls.rotateSpeed = 0.8;
        controls.zoomSpeed = 0.7;
        const studio = new RoomEnvironment(),
            pmrem = new T.PMREMGenerator(renderer);
        environment = pmrem.fromScene(studio, 0.035);
        studio.dispose();
        pmrem.dispose();
        scene.environment = environment.texture;
        scene.environmentIntensity = 0.62;
        scene.add(new T.HemisphereLight(0xfffaf1, 0x927457, 1.6));
        const key = new T.DirectionalLight(0xfff7eb, 2.35),
            fill = new T.DirectionalLight(0xffe8ca, 1.15);
        key.position.set(-3, 5, 4);
        fill.position.set(3, 2, -2);
        scene.add(key, fill);
        const shadowCanvas = document.createElement('canvas');
        shadowCanvas.width = shadowCanvas.height = 256;
        const ctx = shadowCanvas.getContext('2d'),
            gradient = ctx.createRadialGradient(128, 128, 0, 128, 128, 128);
        gradient.addColorStop(0, '#402715c4');
        gradient.addColorStop(0.43, '#4f321c7a');
        gradient.addColorStop(0.6, '#64412530');
        gradient.addColorStop(1, '#6b431500');
        ctx.fillStyle = gradient;
        ctx.fillRect(0, 0, 256, 256);
        const shadowMap = new T.CanvasTexture(shadowCanvas);
        shadowMap.colorSpace = T.SRGBColorSpace;
        shadow = new T.Mesh(
            new T.PlaneGeometry(1.52, 1.36),
            new T.MeshBasicMaterial({
                map: shadowMap,
                transparent: true,
                depthWrite: false,
                toneMapped: false,
            }),
        );
        shadow.rotation.x = -Math.PI / 2;
        shadow.position.y = -0.002;
        assembly.add(shadow);
        model.traverse((o) => {
            if (o.material?.map)
                o.material.map.anisotropy = Math.min(4, renderer.capabilities.getMaxAnisotropy());
        });
        stage.append(canvas);
        let tLift = 0,
            tDoor = 0,
            raised = false,
            open = false,
            last = performance.now();
        const clamp = (t) => Math.max(0, Math.min(1, t));
        function step(now) {
            const elapsed = Math.max(0, now - last);
            last = now;
            tLift = clamp(tLift + ((raised ? 1 : -1) * elapsed) / duration);
            tDoor = clamp(tDoor + ((open ? 1 : -1) * elapsed) / 1450);
        }
        function paint() {
            const height = travel(tLift, 0.04),
                swing = travel(tDoor, 0.18);
            lift.position.y = LIFT_TRAVEL * height;
            door.rotation.y = DOOR_OPEN_ANGLE * swing;
            // Keep the whole moving assembly in view while preserving the visitor’s orbit and zoom.
            assembly.position.set(0.2 * swing, -0.46 - lift.position.y * 0.49, -0.12 * swing);
            const fit = Math.max(
                1.39 + height * 0.83,
                (1.06 + swing * 0.7) / camera.aspect,
                1.39 + swing * 0.24,
            );
            camera.zoom = 1.5 / fit;
            camera.updateProjectionMatrix();
            renderer.render(scene, camera);
            canvas.dataset.liftHeight = lift.position.y.toFixed(4);
            canvas.dataset.doorAngle = door.rotation.y.toFixed(4);
        }
        const moving = () => tLift !== Number(raised) || tDoor !== Number(open);
        function tick() {
            anim = 0;
            if (disposed) return;
            step(performance.now());
            paint();
            if (moving()) anim = requestAnimationFrame(tick);
        }
        function toggle(which) {
            step(performance.now());
            if (which === 'lift') {
                raised = !raised;
                liftButton.textContent = raised ? 'Lower barrel' : 'Raise barrel';
            } else {
                open = !open;
                doorButton.textContent = open ? 'Close door' : 'Open door';
            }
            if (!anim) anim = requestAnimationFrame(tick);
        }
        doorButton.onclick = () => toggle('door');
        liftButton.onclick = () => toggle('lift');
        controls.addEventListener('change', () => {
            if (!disposed && !anim) anim = requestAnimationFrame(tick);
        });
        canvas.addEventListener('keydown', (e) => {
            const key = e.key;
            if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', '+', '=', '-'].includes(key)) return;
            e.preventDefault();
            const s = new T.Spherical().setFromVector3(camera.position);
            if (key === 'ArrowLeft' || key === 'ArrowRight') s.theta += key === 'ArrowLeft' ? -0.15 : 0.15;
            else if (key === 'ArrowUp' || key === 'ArrowDown') s.phi += key === 'ArrowUp' ? -0.1 : 0.1;
            else s.radius *= key === '-' ? 1.12 : 0.89;
            camera.position.setFromSpherical(s);
            controls.update();
        });
        function fitStage() {
            const w = stage.clientWidth,
                h = stage.clientHeight;
            if (!w || !h || disposed) return;
            renderer.setSize(w, h, false);
            camera.aspect = w / h;
            paint();
        }
        resize = new ResizeObserver(fitStage);
        resize.observe(stage);
        fitStage();
        doorButton.disabled = liftButton.disabled = false;
        root.classList.add('ready');
        status.textContent = 'Drag to rotate. Pinch or scroll to zoom.';
    }
    setup().catch(fallback);
    return destroy;
}
