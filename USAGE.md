# Using "Embed an OMERO slide" - a visual guide for teachers

This is for anyone with editing rights in a course who wants to embed an
OMERO microscopy slide into a Label, Page, or Book chapter, with your own
commentary alongside it - no HTML or URLs to type by hand. It assumes
someone else has already configured the OMERO server itself (see
[README.md](README.md) if that's you instead) - but **your own subject
account is something you add yourself**, no admin or manager needed (see
Step 1 below).

The same guide, with the same steps, is also available inside Moodle
itself - look for **"New to this? Read the visual guide"** next to the
"Embed an OMERO slide" tool. This file exists alongside it so the guide is
still readable if you're browsing the repository, or if your institution's
network blocks GitHub images at the point you'd actually want them.

## Step 0: Finding the tool

Go into your course. Look at the row of tabs near the top (Course,
Participants, Grades...) and click **"More"** - a dropdown opens. Click
**"Embed an OMERO slide"**.

If you don't see it there, you don't have editing rights in this
particular course, or it hasn't been enabled yet - ask whoever manages
your Moodle's plugins.

![The course "More" dropdown open, "Embed an OMERO slide" visible](local_omeroembed/pix/guide/step0-more-dropdown.png)

## Step 1: Load a slide

- **Subject account** - a dropdown. Pick whichever matches the department
  or subject area your slide belongs to. Don't see one yet? Click
  **"Manage your OMERO connections"** next to the dropdown (or go directly
  to `local/omeroembed/mysubjects.php?courseid=<id>`) to add your own
  OMERO service-account credentials - entirely self-service, nobody needs
  to set this up for you.
- **Image ID** - the OMERO image ID of the slide you want. You'll already
  know this from having uploaded/found the image in OMERO yourself.
- **Dataset ID (optional)** - only if you want students to be able to
  browse between other images in the same dataset (see "Let students
  browse..." below). Leave blank for a single standalone slide.
- **Let students browse other images in this dataset** - only relevant if
  you gave a Dataset ID. If checked, students see a thumbnail strip they
  can click through. If unchecked, they only ever see the one image.

Then click **Load slide**. You'll see the real, live slide viewer appear -
pan and zoom it exactly like you would in OMERO itself, since it *is*
OMERO, just shown through this page.

![The load-slide row, with a subject account and image ID filled in](local_omeroembed/pix/guide/step1-load-slide.png)

## Step 2: Choose a layout

Three real choices:

- Slide on the left, text on the right
- Text on the left, slide on the right
- Slide only, no write-up text at all

Switching between them later is completely safe - nothing you've already
written is ever lost, no matter how many times you switch back and forth.

![The layout radios, with a real slide already loaded behind them](local_omeroembed/pix/guide/step2-layout.png)

## Viewing options (optional)

Collapsed by default under a small "Viewing options ▾" toggle above the
layout choice - click to expand it. Most teachers never need to touch
anything here, since the defaults already give a clean, uncluttered
slide.

Each checkbox hides one piece of OMERO's own on-screen chrome (its
overview map, coordinate/zoom readout, full-screen button, scale bar,
zoom buttons, or top navigation bar) or shows its ROI markers by default;
Width and Height set the embed's own pixel size, matched to your course
page's real content width so the view looks right once pasted.

![The Viewing options section expanded, showing all seven checkboxes plus the Width/Height fields](local_omeroembed/pix/guide/step2b-viewing-options.png)

## Step 3: Write your text and add view-links

(Skipped if you chose "Slide only".)

If you're used to preparing teaching material with a slide on one side and
your commentary on the other, with certain words linking to a specific
part of the slide, this is that same pattern.

1. Type your write-up in the text box next to the slide, as normal.
2. Pan and zoom the slide to a spot worth pointing out.
3. **Select the relevant word or phrase** in your text (e.g. select the
   word "enamel" in a sentence about enamel).
4. Click **Insert view link**. That text becomes a clickable link - later,
   when a student clicks it, the slide jumps to exactly the view you had
   set up.
5. Repeat for as many different views as you like, even on the same
   image.

![A word selected in the write-up text, next to the "Insert view link" button](local_omeroembed/pix/guide/step3a-select-text.png)
*Select the word or phrase first, then click Insert view link.*

![The same text immediately after clicking "Insert view link" - now visibly a link](local_omeroembed/pix/guide/step3b-view-link-inserted.png)
*The selected text becomes a clickable link.*

## Step 4: Set the opening view (optional)

This is a separate thing from a view-link. A view-link is "clicking this
word jumps the slide to here." The **opening view** is "when this embed
first loads on the page, before anyone clicks anything, this is what it
shows."

To set it: pan/zoom the slide to the position you want it to open on, then
click **Set as opening view**. Unlike a view-link, this doesn't insert
anything into your text - it just quietly remembers that position for
when you generate the final embed.

If you skip this step, the embed just opens showing the whole slide at
its default zoom.

![The "Set as opening view" button](local_omeroembed/pix/guide/step4-opening-view.png)

## Step 5: Generate and paste

1. Click **Generate embed HTML**.
2. Click **Copy to clipboard**.
3. Go to wherever you want the slide to appear - a Label, a Page, a Book
   chapter, anything with Moodle's normal text editor - and paste.
4. Save.

That's it. Students see the slide and your write-up exactly as you built
them. Clicking one of your view-links reloads *only* the slide, not the
whole page, so their place in your text is never lost.

![The Generate/Copy buttons, with a real generated embed preview visible underneath](local_omeroembed/pix/guide/step5-generate-copy.png)

## A few things worth knowing

- **Students never need their own OMERO account.** Everything runs through
  a shared subject account behind the scenes, gated entirely by their
  normal Moodle enrolment.
- **You can come back and load a different slide any time** by revisiting
  the tool and filling in the form again - it doesn't remember or lock in
  your previous choice.
- **If the slide shows "Image not found"** immediately after loading, it's
  usually a temporary hiccup that resolves itself on a retry - if it
  persists, let whoever manages the plugin's settings know.
- **It works in any current browser, and on tablets and phones.** Chrome,
  Edge, Firefox and Safari have all been tested, at desktop, iPad and
  phone screen sizes. On a touch screen, students tap the slide to answer
  a hotspot question or place a pin, and drag to draw a shape. The
  annotation toolbar's buttons are small for fingers, so they need a
  careful tap.

## Organising your OMERO connections

A connection is the OMERO account your slides are shown through. Students never see its username or password, but they can see whatever that account can see in OMERO - so how you organise your connections decides who can see which slides.

- **One connection per course or year group.** For example "Oral biology BDS1" and "Oral biology BDS2", each an OMERO account that can only see that year's slides. A connection only works in the courses where it is in use, so BDS1 students cannot reach BDS2 slides.
- **A connection starts working in a course when you use it there** - by pressing "Load slide" with it in this tool, or by saving a hotspot question with it. Until then only you can preview it, even in a course you teach.
- **Keep exam or unreleased slides behind their own connection,** and only use it in the course that needs it.
- **Old courses keep working.** Students who go back to a previous year's course still see its slides, even after you have stopped teaching it. Do not delete a connection, or change what its OMERO account can see, while an old course still relies on it.
- **Copying a course.** When a course is backed up and restored, copied or imported, or one of your hotspot questions is used from a shared question bank, your connection goes with the content so it keeps working in the new course. You get a notification when that happens in a course you do not teach.
- **You stay in control.** "Manage your OMERO connections" lists every course that can use each of your connections. Remove a course there and its slides stop loading for students.

## Hotspot questions

A hotspot question asks a student to click directly on the slide to
answer - e.g. "Where is Meckel's cartilage?" - instead of choosing from a
written list. They find out right away whether they clicked in the right
place.

**To set one up**: choose the "Image with a short question below" layout
- hotspot questions only work with this layout. A new **Hotspot question**
dropdown appears: choose **Single region** (one correct spot) or
**Multiple regions** (any one of several correct spots counts - useful
when the same feature appears more than once on the slide). A small
drawing toolbar appears on the live preview - draw the correct region (or
regions) directly on the slide. This region is never sent to a student's
browser before they click - only whether their own click was right or
wrong.

Once a region is drawn, you can fine-tune it: drag the round white handle
above it to **rotate** it to match an angled feature, or drag any of the
4 square white corners to **resize** it - both stay centred on where you
originally drew it. For multiple regions, click a region first to select
it (needed for "Delete region" too) - the handles only ever show for
whichever one is currently selected.

Write your question in the text box below the slide, same as any other
layout.

![The Layout section with "Image with a short question below" selected and the Hotspot question dropdown visible](local_omeroembed/pix/guide/hotspot-a-layout.png)
*Choosing the layout and hotspot mode.*

![The drawing toolbar mid-use on the live preview, with one region already marked and a second being drawn](local_omeroembed/pix/guide/hotspot-b-drawing.png)
*Drawing a region directly on the slide (one already placed, a second being drawn).*

![A student-facing hotspot question right after a correct click, with the "Correct!" feedback visible](local_omeroembed/pix/guide/hotspot-c-feedback.png)
*What a student sees immediately after a correct click.*

![A drawn region selected, showing the round rotate handle above it and the 4 square resize handles at its corners, mid-rotation](local_omeroembed/pix/guide/hotspot-d-rotate-resize.png)
*A selected region, mid-rotation, with the resize handles at its corners.*

#### Drawing and adjusting a region, step by step

The drawing toolbar has an ellipse-mode button, a rectangle-mode button, a
lock button, and Clear - nothing is drawn until ellipse or rectangle mode
is switched on.

**Press at the centre of the feature you're marking, then drag outward** -
not corner-to-corner like many drawing tools. Wherever you first press
becomes the region's centre; how far you drag sets how far it extends in
every direction. Starting the drag anywhere other than the centre offsets
the whole region from where you meant to mark it.

![The drawing toolbar before anything is selected: ellipse mode, rectangle mode, the lock button, and Clear](local_omeroembed/pix/guide/hotspot-e-toolbar-default.jpg)
*Nothing is drawn until ellipse or rectangle mode is switched on.*

![Ellipse mode switched on - the button highlights to show it's active](local_omeroembed/pix/guide/hotspot-f-ellipse-mode-active.jpg)
*Ellipse mode active.*

![Rectangle mode switched on instead - the two modes are mutually exclusive](local_omeroembed/pix/guide/hotspot-g-rectangle-mode-active.jpg)
*Rectangle mode active.*

![A rectangle mid-draw, dragged outward from its centre point](local_omeroembed/pix/guide/hotspot-h-drawing-rectangle.jpg)
*Press at the centre, then drag outward - not corner-to-corner.*

Hold Shift while dragging - or switch the lock button on first - to
constrain the shape to a perfect circle or square instead of a free
ellipse/rectangle.

![The same drag with the lock switched on, constraining the shape to a perfect square](local_omeroembed/pix/guide/hotspot-i-lock-square.jpg)
*Hold Shift, or switch on the lock button, to constrain to a circle or square.*

After drawing, the mode button you used stays switched on, so you can draw
several regions in a row without reselecting it each time. To select an
already-drawn region instead - needed to reshape, rotate, or delete just
that one - click that same mode button again first, to switch it off.
Clicking a region while a draw mode is still active starts a new region
there instead of selecting the existing one.

Only the currently-selected region shows its rotate handle (the round
handle above it) and its 4 square resize handles at the corners - every
other region stays a plain dashed outline until you click it instead.
"Delete region" only ever removes whichever one is currently selected.

Resize and rotate are the only two ways to adjust a region once it's
drawn - there's no way to drag it to a different spot. If you drew one in
the wrong place, delete it and draw it again rather than trying to move
it.

![Two regions drawn with both draw modes switched off - the left one unselected (a plain dashed outline), the right one selected, showing its rotate handle and 4 resize corner handles](local_omeroembed/pix/guide/hotspot-j-selected-rotate-resize.jpg)
*Switch off the draw mode, then click a region to select it - only the selected one shows its handles.*

There's also a separate, fuller Moodle quiz question type
(`qtype_omerohotspot`/`qtype_omerohotspotmulti`) for graded hotspot
questions inside a real Moodle quiz - a different, deeper integration than
the standalone embed hotspot covered above. Ask whoever manages your
Moodle's plugins if you want graded quiz hotspots.
