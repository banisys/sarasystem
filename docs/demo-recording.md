# Recording customer demos

Record one SaraSystem workflow per clip. The approved “Create branch” demo runs for 26 seconds. It starts on the branches list, opens the creation form, enters fictional details for «شعبه نارون», selects a turquoise palette, submits the form, and ends with the new branch visible in the list.

## Preparation

- Choose the starting screen, the two or three interactions the customer should notice, and the visible result that proves the workflow succeeded. Aim for 25–35 seconds for a short form demo.
- Use the local demo environment with a test account and fictional data. Open a dedicated Chrome profile, sign in before recording, and check the visible page for sensitive information. For repeated takes that create records, use a fresh demo identifier or restore the disposable demo state.
- Run the recording tools on the host. The approved take used Chrome DevTools Protocol (CDP) from a Node.js script for browser control and capture, and FFmpeg for encoding. Use a dedicated Chrome session with the debugging endpoint restricted to loopback.

## Recording

1. Inspect the live page once to identify the relevant controls and the success condition. Put the whole workflow in one reusable script so subsequent takes run without model calls for individual interactions.
2. Set the browser viewport to 1920 × 1080 and wait for the starting page and fonts to load before capture. Record the browser viewport directly, with a pointer rendered inside the page so its movement is captured.
3. Use browser mouse and keyboard events to click, type, select options, and submit through the actual UI. Give the pointer a short, smooth path before each click. Type key values visibly and fill routine fields quickly. Wait for the relevant UI state before proceeding.
4. Confirm the result in the UI and hold it on screen for two to three seconds. For a creation flow, check for the new row by its unique identifier. Stop the capture and encode the clip as a 1920 × 1080 H.264 MP4 at 30 fps. Keep the output to the UI and pointer, without an audio track, subtitles, title cards, or callouts.
5. Inspect the recording at the start, during data entry, and after submission. Check that the pointer is visible, the text is readable, and the success state is on screen. Use `ffprobe` to confirm resolution, frame rate, H.264 video, and the absence of audio and subtitle streams. Deliver the MP4 and the script, with any scenario parameters needed for a fresh take.

## Capture and verification details

The branch script opened a separate Chrome session on `127.0.0.1:9266`. It used `Page.startScreencast` to receive JPEG frames and acknowledged each frame as it arrived. When encoding, it held the most recent frame until the next timestamp so pauses on static pages retained their duration. FFmpeg encoded the result with `libx264`, `yuv420p`, and `+faststart`.

```bash
ffprobe -v error -show_entries stream=codec_type,codec_name,width,height,r_frame_rate:format=duration -of json demo.mp4
```

Expect one stream with `codec_type=video`, `codec_name=h264`, dimensions `1920x1080`, and `r_frame_rate=30/1`.

## Prompt template

```text
Record a customer demo of [workflow] using the workflow in docs/demo-recording.md.
Start on [page] in the local demo environment, already signed in as [test role].
Show these actions in order: [actions].
Use these fictional values: [fields and values].
End when [visible success condition], and leave that result on screen for 2–3 seconds.
Deliver a 25–35 second H.264 MP4 at 1920 × 1080 and 30 fps, plus the reusable script.
Show the pointer, clicks, visible data entry, and submission. Omit audio, subtitles, and callouts.
```
