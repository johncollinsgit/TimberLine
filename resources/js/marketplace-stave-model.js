import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { MeshoptDecoder } from 'three/addons/libs/meshopt_decoder.module.js';

export async function inspectPiece(name, url) {
    const viewer = document.createElement('dialog');
    viewer.setAttribute('aria-label', name + ' in 3D');
    viewer.className = 'stave-spin';
    viewer.innerHTML = '<header><div><b></b><small>3D reference · Finish shown may vary</small></div><button autofocus>Close</button></header>' +
        '<div class="stave-spin-stage"><p role="status">Opening 3D view…</p></div>' +
        '<div class="stave-spin-tools"><button data-reset-view>Reset view</button></div>' +
        '<p>Drag to rotate. Pinch or scroll to zoom.</p>';
    viewer.querySelector('b').textContent = name;
    document.body.append(viewer);
    viewer.showModal();
    viewer.querySelector('button').onclick = () => viewer.close();
    const stage = viewer.querySelector('.stave-spin-stage');
    const status = stage.querySelector('p');
    const tools = viewer.querySelector('.stave-spin-tools');
    let renderer, controls, env, observer, scene, animations, model;
    const dispose = tree => tree?.traverse(object => {
        if (!object.isMesh) return;
        object.geometry.dispose();
        for (const mat of [object.material].flat()) {
            Object.values(mat).forEach(value => { if (value?.isTexture) value.dispose(); });
            mat.dispose();
        }
    });
    viewer.onclose = () => {
        observer?.disconnect();
        renderer?.setAnimationLoop(null);
        animations?.stopAllAction();
        controls?.dispose();
        dispose(scene);
        env?.dispose();
        renderer?.dispose();
        viewer.remove();
    };
    try {
        const gltf = await new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).loadAsync(url);
        model = gltf.scene;
        if (!viewer.open) { dispose(model); return; }
        renderer = new THREE.WebGLRenderer({antialias:true,alpha:true});
        renderer.setPixelRatio(Math.min(window.devicePixelRatio,2));
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        renderer.toneMappingExposure = 1.05;
        renderer.domElement.tabIndex = 0;
        renderer.domElement.setAttribute('aria-label',name+' 3D model. Arrow keys turn the model.');
        stage.append(renderer.domElement);
        scene = new THREE.Scene();
        const pmrem = new THREE.PMREMGenerator(renderer);
        const room = new RoomEnvironment();
        env = pmrem.fromScene(room, .04);
        room.dispose();
        pmrem.dispose();
        scene.environment = env.texture;
        scene.environmentIntensity = .66;
        scene.add(new THREE.HemisphereLight(0xfffaf1,0x917151,1.5));
        const sun = new THREE.DirectionalLight(0xfff4da,2.1);
        sun.position.set(-2.4,4,3);
        scene.add(sun);
        const pivot = new THREE.Group();
        pivot.add(model);
        scene.add(pivot);
        animations = new THREE.AnimationMixer(model);
        const actions = [];
        function motion(key, openLabel, closeLabel, initial) {
            const clip=gltf.animations.find(c=>c.name===key);
            if(!clip) return;
            const action=animations.clipAction(clip);
            action.setLoop(THREE.LoopOnce,1);
            action.clampWhenFinished=true;
            action.play();
            action.paused=true;
            const item={action, value:initial, target:initial, duration:clip.duration};
            actions.push(item);
            const button=document.createElement('button');
            button.textContent=initial ? closeLabel : openLabel;
            button.onclick=()=>{
                item.target=1-item.target;
                button.textContent=item.target ? closeLabel : openLabel;
            };
            tools.prepend(button);
        }
        motion('raise','Raise lift','Lower lift',1);
        motion('open_door','Open door','Close door',0);
        const setTime=(action,t)=>{action.time=Math.max(0,Math.min(t,action.getClip().duration-.0001));};
        const bounds=new THREE.Box3();
        for(const pos of [0,1]){
            for(const item of actions) setTime(item.action,pos*item.duration);
            animations.update(0);
            bounds.expandByObject(model,true);
        }
        const span=bounds.getSize(new THREE.Vector3());
        pivot.position.copy(bounds.getCenter(new THREE.Vector3())).negate();
        const camera=new THREE.PerspectiveCamera(34,1,.01,100);
        controls=new OrbitControls(camera,renderer.domElement);
        controls.enableDamping=true;
        controls.enablePan=false;
        controls.maxPolarAngle=Math.PI*.53;
        controls.minPolarAngle=.12;
        const fit=()=>{
            const w=stage.clientWidth,h=stage.clientHeight;
            if(!w || !h) return;
            camera.aspect=w/h;
            camera.updateProjectionMatrix();
            renderer.setSize(w,h);
            const size=Math.max(span.y+.12*span.z,Math.max(span.x,span.z)/camera.aspect);
            const distance=size*1.9+span.z*.34;
            controls.minDistance=distance*.36;
            controls.maxDistance=distance*2;
            camera.position.set(.39, actions.length ? .21 : .72, .92).normalize().multiplyScalar(distance);
            controls.update();
        };
        tools.querySelector('[data-reset-view]').onclick=fit;
        observer=new ResizeObserver(fit);
        observer.observe(stage);
        fit();
        renderer.domElement.onkeydown=e=>{
            if(!['ArrowLeft','ArrowRight'].includes(e.key))return;
            camera.position.applyAxisAngle(new THREE.Vector3(0,1,0),e.key==='ArrowRight'?.18:-.18);
            controls.update();
            e.preventDefault();
        };
        let last=performance.now();
        status.remove();
        viewer.dataset.ready='1';
        renderer.setAnimationLoop(now=>{
            const step=Math.min(50,Math.max(0,now-last))/1300;
            last=now;
            for(const item of actions){
                item.value+=Math.sign(item.target-item.value)*Math.min(step,Math.abs(item.target-item.value));
                setTime(item.action,item.duration*item.value*item.value*(3-2*item.value));
            }
            animations.update(0);
            controls.update();
            renderer.render(scene,camera);
        });
    } catch {
        status.textContent='This device could not open the 3D model. Close this window to continue in the room.';
        tools.hidden=true;
    }
}
