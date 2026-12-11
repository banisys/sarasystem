# Recording customer demos

Record one Madreseyeto workflow per clip and show the related screens needed to understand it. For branch management, include the branches list, all five create-form tabs, the saved branch, the 3D organization map and the branch building reached from that map.

## Preparation

- List the screens, form tabs, related views, and visible success condition before recording. Aim for 25–35 seconds for a short form demo and allow more time when the workflow spans several screens.
- Use dark mode for every recording. Verify that the panel starts in dark mode and stays in it after navigation.
- Use the local demo environment with a test account and fictional data. Open a dedicated Chrome profile, sign in before recording, and check the visible page for sensitive information. For repeated takes that create records, use a fresh demo identifier or restore the disposable demo state.
- Run the recording tools on the host. The approved take used Chrome DevTools Protocol (CDP) from a Node.js script for browser control and capture, and FFmpeg for encoding. Use a dedicated Chrome session with the debugging endpoint restricted to loopback.

## Recording

1. Inspect the live page once to identify the relevant controls and the success condition. Put the whole workflow in one reusable script so subsequent takes run without model calls for individual interactions.
2. Set the browser viewport to 1920 × 1080 and wait for the starting page and fonts to load before capture. Record the browser viewport directly, with a pointer rendered inside the page so its movement is captured.
3. Use browser mouse and keyboard events to click, type, select options, and submit through the actual UI. Give the pointer a short, smooth path before each click. Type key values visibly and fill routine fields quickly. Wait for the relevant UI state before proceeding.
4. Confirm the result in the UI. For a creation flow, check for the new row by its unique identifier and show how to find the record in the related views. Hold the closing result on screen for two to three seconds. Stop the capture and encode the clip as a 1920 × 1080 H.264 MP4 at 30 fps. Keep the output to the UI and pointer, without an audio track, subtitles, title cards, or callouts.
5. Inspect the recording at the start, during data entry, and after submission. Check that the pointer is visible, the text is readable, dark mode persists, and every screen on the checklist appears in the video. Use `ffprobe` to confirm resolution, frame rate, H.264 video, and the absence of audio and subtitle streams. Deliver the MP4 and the script, with any scenario parameters needed for a fresh take.

## Capture and verification details

The branch script opened a separate Chrome session on `127.0.0.1:9266`. It used `Page.startScreencast` to receive JPEG frames and acknowledged each frame as it arrived. When encoding, it held the most recent frame until the next timestamp so pauses on static pages retained their duration. FFmpeg encoded the result with `libx264`, `yuv420p`, and `+faststart`.

```bash
ffprobe -v error -show_entries stream=codec_type,codec_name,width,height,r_frame_rate:format=duration -of json demo.mp4
```

Expect one stream with `codec_type=video`, `codec_name=h264`, dimensions `1920x1080`, and `r_frame_rate=30/1`.

## Prompt template

```text
Record a customer demo of [workflow] using the workflow in docs/demo-recording.md.
Start on [page] in the local demo environment, already signed in as [test role] with dark mode enabled.
Show these screens and actions in order: [checklist, including related views].
Use these fictional values: [fields and values].
End when [visible success condition], and leave that result on screen for 2–3 seconds.
Deliver an H.264 MP4 at 1920 × 1080 and 30 fps, plus the reusable script.
Show the pointer, clicks, visible data entry, and submission. Omit audio, subtitles, and callouts.
```
