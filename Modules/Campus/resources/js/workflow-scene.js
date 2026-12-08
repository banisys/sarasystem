import {
    Color,
    ConeGeometry,
    CylinderGeometry,
    Group,
    InstancedMesh,
    Matrix4,
    Mesh,
    MeshBasicMaterial,
    MeshLambertMaterial,
    MeshStandardMaterial,
    QuadraticBezierCurve3,
    Quaternion,
    Vector3,
} from 'three';
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js';
import { createStage } from '@/scene/stage.js';
import { BoxBatch, recolor, VIEWS } from './blocks.js';
import { makeBeams } from './power.js';

/**
 * A workflow as a staircase (ADR 0064): each step a platform one stair higher than
 * the one before, in the lane of its tenant. Green arrows are approvals, red
 * exits are rejections, and dashed amber arcs are returns.
 */

const SPACING = 7.6;
const LANE_GAP = 5.6;
const PLATFORM_WIDTH = 4.65;
const PLATFORM_DEPTH = 3.25;
const TOP_THICKNESS = 0.24;
const MAX_RISE = 0.42;
const MAX_TOTAL_RISE = 3;
const FLOW_RADIUS = 0.058;
const ARC_RADIUS = 0.048;
const TERMINAL_RADIUS = 0.86;
const MOVE_MS = 900;
const STOP_MS = 2600;

const COLORS = {
    ground: '#536274',
    lane: '#64748b',
    base: '#657389',
    surface: '#c3ceda',
    selected: '#f1f5f9',
    inactiveBase: '#485569',
    inactiveSurface: '#8a97a8',
    terminal: '#a4b2c2',
    approve: '#34b482',
    reject: '#ef7076',
    return: '#e6ab55',
    token: '#eff6ff',
    fadedRoute: '#8591a2',
};

const WORKFLOW_VIEWS = { ...VIEWS, corner: new Vector3(0.42, 0.72, 1).normalize() };

/**
 * Arrow heads, recoloured with the beams they end.
 */
function makeHeads(heads) {
    const mesh = new InstancedMesh(new ConeGeometry(0.13, 0.4, 10), new MeshLambertMaterial({ color: '#ffffff' }), Math.max(1, heads.length));
    const up = new Vector3(0, 1, 0);
    const matrix = new Matrix4();
    const rotation = new Quaternion();
    const scale = new Vector3(1, 1, 1);
    const color = new Color();

    mesh.count = heads.length;
    heads.forEach((head, index) => {
        rotation.setFromUnitVectors(up, head.direction);
        matrix.compose(head.position, rotation, scale);
        mesh.setMatrixAt(index, matrix);
        mesh.setColorAt(index, color.set(head.color));
    });

    return mesh;
}

/**
 * A dashed arc going back from one platform to an earlier one.
 */
function arcBetween(from, to, color) {
    const span = from.distanceTo(to);
    const middle = from.clone().add(to).multiplyScalar(0.5);
    const control = middle.add(new Vector3(0, 0.9 + span * 0.13, -1.2));
    const curve = new QuadraticBezierCurve3(from, control, to);
    const points = curve.getSpacedPoints(Math.max(8, Math.ceil(curve.getLength() / 0.48)));

    return {
        beams: points.slice(1).flatMap((point, index) => (index % 2 === 0 ? [{ from: points[index], to: point, color }] : [])),
        head: {
            position: to,
            direction: curve.getTangent(1).normalize(),
            color,
        },
    };
}

/**
 * @param {HTMLElement} element
 * @param {HTMLElement} tooltip
 * @param {object} data WorkflowScene::scene()
 * @param {object} callbacks
 * @param {(picked: ?object) => void} callbacks.onSelect a step, a lane, the start or the end was clicked
 * @param {(stop: ?object) => void} callbacks.onPlay the played case reached a stop; null when it's over
 */
export function mountWorkflowScene(element, tooltip, data, { onSelect, onPlay }) {
    const world = new Group();
    const steps = data.steps;
    const count = steps.length;
    const rise = Math.min(MAX_RISE, MAX_TOTAL_RISE / count);
    const laneZ = (lane) => ((data.lanes.length - 1) / 2 - lane) * LANE_GAP;
    // The start is -1 and the end is `count`; Persian reads from the right.
    const pathX = (index) => ((count - 1) / 2 - index) * SPACING;
    const top = (index) => 0.42 + (index + 1) * rise;
    const stationAt = (step) => new Vector3(pathX(step.index), top(step.index), laneZ(step.lane));

    const length = (count + 1) * SPACING + PLATFORM_WIDTH;
    const depth = data.lanes.length * LANE_GAP;
    const height = top(count) + 1.5;

    const matte = (color) => new MeshStandardMaterial({ color, roughness: 0.9 });
    const ground = new Mesh(new RoundedBoxGeometry(length + 0.8, 0.26, depth + 0.5, 2, 0.11), matte(COLORS.ground));
    ground.position.y = -0.13;
    const lanes = new BoxBatch();
    const bases = new BoxBatch();
    const terminalBases = new BoxBatch();
    const surfaces = new InstancedMesh(
        new RoundedBoxGeometry(PLATFORM_WIDTH, TOP_THICKNESS, PLATFORM_DEPTH, 2, 0.1),
        matte('#ffffff'),
        count,
    );
    const matrix = new Matrix4();
    const targets = [];

    data.lanes.forEach((lane) => {
        const z = laneZ(lane.index);
        const edge = z + LANE_GAP / 2 - 0.25;
        const tone = new Color(COLORS.lane).lerp(new Color(lane.color), 0.07);
        const stripe = new Color(COLORS.surface).lerp(new Color(lane.color), 0.58);
        lanes.add(length, 0.06, LANE_GAP - 0.38, tone, 0, 0.03, z);
        lanes.add(length, 0.018, 0.055, stripe, 0, 0.07, edge);
        targets.push({
            position: new Vector3(pathX(-0.65), 0.12, edge),
            style: 'lane',
            text: lane.name,
            data: { kind: 'lane', ...lane },
        });
    });

    // The two ends.
    const startAt = new Vector3(pathX(-1), top(-1), laneZ(steps[0].lane));
    const finishAt = new Vector3(pathX(count), top(count), laneZ(steps[count - 1].lane));

    for (const at of [startAt, finishAt]) {
        const terminal = new Mesh(new CylinderGeometry(TERMINAL_RADIUS, TERMINAL_RADIUS + 0.13, at.y, 40), matte(COLORS.terminal));
        terminal.position.copy(at).setY(at.y / 2);
        world.add(terminal);
    }

    targets.push(
        { position: startAt.clone(), text: 'شروع', data: { kind: 'start' } },
        { position: finishAt.clone(), text: 'پایان', data: { kind: 'finish' } },
    );

    steps.forEach((step) => {
        const at = stationAt(step);
        const baseHeight = at.y - TOP_THICKNESS;
        bases.add(PLATFORM_WIDTH - 0.22, baseHeight, PLATFORM_DEPTH - 0.22, COLORS.base, at.x, baseHeight / 2, at.z);
        surfaces.setMatrixAt(step.index, matrix.makeTranslation(at.x, at.y - TOP_THICKNESS / 2, at.z));
        surfaces.setColorAt(step.index, new Color(COLORS.surface));

        if (step.rejects) {
            const from = new Vector3(at.x, at.y + 0.08, at.z + PLATFORM_DEPTH / 2);
            const to = new Vector3(at.x - 0.7, 0.22, at.z + PLATFORM_DEPTH / 2 + 0.84);
            terminalBases.add(0.63, 0.15, 0.44, COLORS.reject, to.x, 0.145, to.z);
            step.rejectExit = { from, to };
        }

        targets.push({
            position: at.clone().add(new Vector3(0, 0.14, 0)),
            text: `${step.number}. ${step.name}`,
            detail: `${step.assignee}${step.openCases > 0 ? ` · ${step.openCases}\u00a0پرونده` : ''}`,
            data: step,
        });
    });

    // Approvals; `edges` keeps which steps each one joins, -1 and `count` being the two ends.
    const placeOf = (index) => {
        if (index === -1) {
            return startAt;
        }

        return index === count ? finishAt : stationAt(steps[index]);
    };
    const heads = [];
    const flow = [];

    for (let index = -1; index < count; index++) {
        const direction = placeOf(index + 1).clone().sub(placeOf(index)).normalize();
        const from = placeOf(index).clone().add(new Vector3(0, 0.11, 0)).addScaledVector(direction, index === -1 ? TERMINAL_RADIUS : PLATFORM_WIDTH / 2);
        const to = placeOf(index + 1).clone().add(new Vector3(0, 0.11, 0)).addScaledVector(direction, index + 1 === count ? -TERMINAL_RADIUS : -PLATFORM_WIDTH / 2);

        flow.push({ from, to, color: COLORS.approve, kind: 'approve', index });
        heads.push({ position: to, direction, color: COLORS.approve, kind: 'approve', index });
    }

    steps.filter((step) => step.rejectExit).forEach((step) => {
        const { from, to } = step.rejectExit;
        const direction = to.clone().sub(from).normalize();

        flow.push({ from, to, color: COLORS.reject, kind: 'reject', index: step.index });
        heads.push({ position: to, direction, color: COLORS.reject, kind: 'reject', index: step.index });
    });

    // At rest, one arc back to the step before; clicking a step shows all of its arcs.
    const arcEnd = (step) => stationAt(step).add(new Vector3(0, 0.12, -PLATFORM_DEPTH / 2 + 0.12));
    const restingArcs = new Group();
    const arcs = steps.filter((step) => step.returns).map((step) => ({
        step,
        ...arcBetween(arcEnd(step), arcEnd(steps[step.index - 1]), COLORS.return),
    }));

    const flowMesh = makeBeams(flow, FLOW_RADIUS);
    const headMesh = makeHeads(heads);

    if (arcs.length > 0) {
        restingArcs.add(makeBeams(arcs.flatMap((arc) => arc.beams), ARC_RADIUS), makeHeads(arcs.map((arc) => arc.head)));
    }

    const baseMesh = bases.toMesh();
    world.add(ground, lanes.toMesh(), baseMesh, surfaces, flowMesh, headMesh, restingArcs);
    if (terminalBases.boxes.length > 0) {
        world.add(terminalBases.toMesh());
    }

    const token = new Mesh(new RoundedBoxGeometry(1.0, 0.17, 0.65, 2, 0.08), new MeshBasicMaterial({ color: COLORS.token }));
    token.visible = false;
    world.add(token);

    let pickedArcs = null;

    const clearPickedArcs = () => {
        if (pickedArcs) {
            world.remove(pickedArcs);
            pickedArcs.traverse((object) => {
                object.geometry?.dispose();
                object.material?.dispose();
                object.dispose?.();
            });
            pickedArcs = null;
        }
    };

    /**
     * Keeps the colour of what matters to the picked step or lane, and fades the rest.
     */
    const highlight = (picked) => {
        const isStep = picked?.kind === 'step';
        const isLane = picked?.kind === 'lane';
        const stepIsOn = (step) => !picked
            || !(isStep || isLane)
            || (isStep && Math.abs(step.index - picked.index) <= 1)
            || (isLane && step.lane === picked.index);

        recolor(baseMesh, steps.map((step) => (stepIsOn(step) ? COLORS.base : COLORS.inactiveBase)));
        recolor(surfaces, steps.map((step) => {
            if (isStep && step.index === picked.index) {
                return COLORS.selected;
            }

            return stepIsOn(step) ? COLORS.surface : COLORS.inactiveSurface;
        }));

        const edgeColor = (edge) => {
            if (!isStep && !isLane) {
                return edge.color;
            }

            if (isLane) {
                return COLORS.fadedRoute;
            }

            const touches = edge.kind === 'approve' ? [edge.index, edge.index + 1].includes(picked.index) : edge.index === picked.index;

            return touches ? edge.color : COLORS.fadedRoute;
        };

        recolor(flowMesh, flow.map(edgeColor));
        recolor(headMesh, heads.map(edgeColor));

        clearPickedArcs();
        restingArcs.visible = !isStep && !isLane;

        // All the arcs of the picked step: it can return to any step before it.
        if (isStep && picked.returns) {
            const all = steps.slice(0, picked.index).map((earlier) => arcBetween(arcEnd(picked), arcEnd(earlier), COLORS.return));

            pickedArcs = new Group();
            pickedArcs.add(makeBeams(all.flatMap((arc) => arc.beams), ARC_RADIUS), makeHeads(all.map((arc) => arc.head)));
            world.add(pickedArcs);
        }

        stage.requestRender();
    };

    // Playing a case along the path.
    let timer = null;
    let moveFrame = null;

    const stop = () => {
        clearTimeout(timer);
        cancelAnimationFrame(moveFrame);
        timer = null;
        moveFrame = null;
        token.visible = false;
        stage.requestRender();
    };

    const tokenAt = (index) => placeOf(index).clone().add(new Vector3(0, 0.24, 0.72));

    const announce = (index) => {
        if (index === -1) {
            onPlay({ kind: 'start' });
        } else if (index === count) {
            onPlay({ kind: 'finish' });
        } else {
            onPlay(steps[index]);
        }
    };

    const arrive = (index) => {
        token.position.copy(tokenAt(index));
        announce(index);

        highlight(index >= 0 && index < count ? steps[index] : null);

        timer = setTimeout(() => {
            if (index === count) {
                stop();
                highlight(null);
                onPlay(null);
            } else {
                travel(index);
            }
        }, STOP_MS);
    };

    const travel = (index) => {
        const from = tokenAt(index);
        const to = tokenAt(index + 1);

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            arrive(index + 1);

            return;
        }

        const started = performance.now();
        const frame = (now) => {
            const progress = Math.min((now - started) / MOVE_MS, 1);

            token.position.lerpVectors(from, to, progress);
            stage.requestRender();

            if (progress < 1) {
                moveFrame = requestAnimationFrame(frame);
            } else {
                arrive(index + 1);
            }
        };

        moveFrame = requestAnimationFrame(frame);
    };

    // The path is long and low: on a wide screen it can fill the width, which a
    // ball around it wouldn't.
    const widthFit = Math.hypot(length, depth * 0.45) * 0.58;
    const heightFit = (depth * 0.65 + height) * 0.73;
    const fitHalfHeight = (aspect) => Math.max(widthFit / aspect, heightFit);
    const aspect = element.clientWidth / Math.max(1, element.clientHeight);

    const stage = createStage(element, tooltip, {
        world,
        targets,
        radius: fitHalfHeight(Math.max(1, aspect)),
        home: new Vector3(0, height * 0.35, 0),
        orthographicHalfHeight: fitHalfHeight,
        panLimit: new Vector3(length / 2, height, depth / 2 + 4),
        views: WORKFLOW_VIEWS,
        onSelect(picked) {
            if (timer !== null || moveFrame !== null) {
                stop();
                onPlay(null);
            }

            highlight(picked);
            onSelect?.(picked);
        },
    });

    return {
        ...stage,
        play() {
            stop();
            stage.clearSelection();
            onSelect?.(null);
            token.visible = true;
            arrive(-1);
        },
        stopPlaying() {
            stop();
            highlight(null);
            onPlay(null);
        },
        clearSelection() {
            stage.clearSelection();
            highlight(null);
        },
        dispose() {
            clearTimeout(timer);
            cancelAnimationFrame(moveFrame);
            clearPickedArcs();
            stage.dispose();
        },
    };
}
