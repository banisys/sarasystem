# 0064 — A workflow's 3D view

- **Date:** 2026-11-06
- **Status:** accepted

## Context
The user asked for a button on a workflow's page («نمایش فرایند», `workflows/{id}`) that shows the workflow as a 3D model, so that people really understand it. The flowchart on that page already lists every step, but it reads as a list: it doesn't show at a glance how a case passes between tenants, where it can end, or how far back it can go.

## Options considered
- **A flat flowchart tilted into 3D** — little to learn / adds nothing the page doesn't show.
- **A building, with a floor per step, like the other Campus views** — familiar / the path and its exits are hidden inside it.
- **A staircase in lanes, with a case played along it** — the height is progress, a lane is a tenant, the exits are visible paths, and the playback tells the story / a long workflow gets long.

## Decision
**A staircase in lanes**, in the Campus module so that one switch controls all 3D (ADR 0051). The core only offers a hook, `WorkflowResource::addViewPageActionsUsing()`, like the roles' and tenants' lists (ADR 0056, ADR 0057).
- [WorkflowScene](../../Modules/Campus/app/Services/WorkflowScene.php) builds on `WorkflowFlowchart::ofWorkflow()`, so the view can't disagree with the flowchart, and adds a lane per tenant, in the order they first appear, and each step's outcomes in words.
- [workflow-scene.js](../../Modules/Campus/resources/js/workflow-scene.js): low, matte platforms rise from right to left in an orthographic view. Each platform's label gives the assignee and any open-case count. Tinted lane edges identify branches. Green arrows mark approval, red exits mark rejection, and dashed amber arcs mark return.
- A step can return to any earlier step (`WorkflowEngine::returnTo()`). Drawing all those arcs at once hides everything, so at rest each step shows the arc to the step before, and clicking it shows all of its arcs.
- Clicking a step, lane, start or end opens a card and fades what isn't related.
- «پخش مسیر» moves a case along the approvals, stopping at each step with a caption. It only plays on the screen and changes no data. Frames are drawn only while it moves (ADR 0049); with reduced motion the case jumps from stop to stop.
- It shows nothing new: anyone who can open the page already sees the same steps, assignees and open-case counts in the flowchart, so it has no permission of its own. The data is built only when the modal opens, and three.js loads then too.

- The [shared person figure](../../resources/js/scene/person-figure.js) is used by session rooms and both pyramids. It lives in core beside `stage.js` so Class and Campus can use it independently (ADR 0041).

## Consequences
- The view follows the workflow's definition by itself; the designer needs no 3D settings.
- It shows the definition and the current open cases, not one case's history; that stays in the case's flowchart (ADR 0043).
- Beyond about 12 steps the path gets long and small, so names start off (hovering still shows them).
- Stairs show order, not importance or duration.
