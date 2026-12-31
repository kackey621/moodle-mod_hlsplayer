# Activity Completion

HLS Player integrates with Moodle's activity completion system via a custom completion rule: **Require view percentage** (`completionminview`).

---

## How It Works

### The `completionminview` Rule

When you set a **Require view percentage** value (e.g., 95), Moodle marks the activity complete for a student when their recorded viewing percentage reaches or exceeds that threshold.

- Default value: **95** (student must watch at least 95% of the video)
- Valid range: **0–100**
- Setting to **0** disables the custom rule — only Moodle's standard "viewed" completion applies

### How the Percentage Is Calculated

```
percentage = floor( maxViewedTime / videoDuration × 100 )
```

- `maxViewedTime` — the furthest second the student has reached (never decreases)
- `videoDuration` — the length stored for the activity. It is stored when a teacher (anyone with `moodle/course:manageactivities`) opens the activity and the video loads
- The result is floored to an integer and capped at **100**

The server accepts viewed time only as fast as real time passes (up to 2× when playback speed adjustment is allowed). A gap of more than 2 minutes between saves counts as 2 minutes.

!!! warning "Open the activity once after adding or changing a video"
    Until a teacher has opened the activity and the video has loaded, the length is unknown and the server has to rely on the percentage sent by the student's browser. This also applies to existing activities after upgrading to v1.0.3. If the video is replaced at the same external URL, open the activity again.

!!! note "What this does not prevent"
    The server cannot tell whether someone is really watching. A student can still leave the video running, or send false progress in real time. Do not use the result as the only evidence for important grades.

### When Completion Is Triggered

Every time the player saves progress (every 10 seconds, on pause, on ended), the server checks:

```
if percentage >= completionminview:
    mark activity COMPLETION_COMPLETE
    update grade book
```

This happens automatically in the background — no student action is required beyond watching the video.

---

## Grade Integration

Completion and grading are linked:

- When the threshold is met → student receives the **Maximum Grade** (e.g., 100)
- When the threshold is not yet met → grade is **0**
- Grading is binary; there is no partial credit

Both completion state and grade update in the same server call.

---

## Edge Cases

!!! note "Changing the threshold after students have started"
    If you increase or decrease the **Require view percentage** after students have already been watching:

    - Students who already completed the activity **remain completed** — their state is not re-evaluated.
    - Students who have not yet completed will need to reach the **new** threshold on their next save.

!!! note "Student never opens the activity"
    Students with no progress record show 0% in the report. Their completion state remains incomplete until they watch.

---

## Enabling Completion in Your Course

Moodle completion tracking must be enabled at the site and course level before activity completion works.

1. **Site level**: Site administration > Advanced features > Enable completion tracking ✓
2. **Course level**: Course settings > Completion tracking > Enable ✓
3. **Activity level**: The **Completion** section appears in the HLS Player settings form — set **Require view percentage** to your desired value.
