# 0201 — Fullscreen for 3D views

- **Date:** 2026-12-06
- **Status:** accepted

## Context
The organization map and other 3D views need more space for exploring their scenes while keeping the camera controls, legend, and details available.

## Options considered
- Use the browser Fullscreen API to expand the existing viewer. The browser manages its top layer and Escape behavior.
- Add a separate, viewport-sized overlay to each viewer. An overlay works without the browser API, but the application would have to manage its stacking, focus, and interaction with the surrounding Filament dialogs.

## Decision
Use the browser Fullscreen API on the existing viewer, including its toolbar and legends. The shared [fullscreen control](../../resources/views/filament/admin/scene-fullscreen-button.blade.php) is available on the organization map, branch buildings, role and staff pyramids, workflow view, and session room including exams. It appears when the browser supports fullscreen for the document.

## Consequences
The same scene and camera settings carry through entry and exit. The shared stage's resize observer updates the canvas and keeps picking and labels aligned. Escape exits browser fullscreen, and the same toolbar button can also return to the original view.
