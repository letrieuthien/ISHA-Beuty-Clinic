# glass menu — build prompt
<!--⁠​​‌‌​​​‌‌‌‌‌​‌​​‌‌‌‌​‌​‌‌​​​‌​‌‌​​‌‌​‌​​‌‌‌‌​​‌​⁠ uberdesigner prompt format v1 · glass-menu · v1.0.0 -->

## Goal
You're building a single full-screen interactive UI piece: **a burger menu in frosted glass**, on a dark stage. At
rest it is a round glass button (152 px) with three short burger lines in the middle of the stage. Opening takes
1.3 s, and every part is timed on one progress value: the button grows into a 520 × 580 glass sheet around the same
centre with no bounce (its corners relax from round to a 48-px radius), the three burger lines spread and stretch
with it and settle as the hairline separators between the rows, the close cross draws in at the top right, the four
items (Work, Studio, Journal, Contact, Geist Light 54 px) rise one by one out of a soft blur with their small mono
numbers (01–04) on the right, and a small liquid-glass lens appears last over the active item's number. Choosing an
item sends the lens gliding to that row on a soft spring: it shrinks a little and stretches along its path with
speed, then settles round; the number under it is magnified with barrel distortion (big in the middle, squeezed at
the rim, never flipped), the active item brightens to a warm white, and a thin warm filament lights beside it. A warm
halo glows behind the open sheet and its top rim warms. Closing (1.05 s) plays it all in reverse: the lens shrinks
away, the items sink back into the blur, the cross folds, and the sheet shrinks back into the button while the
separators gather into the three burger lines. Click the button to open, an item to move the lens, the cross (or
press Escape) to close. Left alone it plays a 10-second loop by itself: open, step through Work, Studio and Journal,
back to Work, close. A click or key press holds the loop off for 6 s.
The design is a 1080 × 1080 stage that scales to fit the window (it fills the window's shorter side) and stays
centred; the backdrop runs on past the stage to the window's edges. No images: everything is CSS plus one SVG for the
lens, in Geist and Geist Mono. Match everything below exactly: layout, colours, layers, every motion number and the
order of every calculation (the files below are given in full; copy them exactly).

## Stack and setup
- Vite + React 19 + TypeScript (strict). Plain CSS: one global tokens file plus CSS Modules per component. No CSS
  framework, no animation library, no other dependencies. Written against create-vite 9.3 (Vite 8.3.5, React 19.3.1,
  TypeScript 7.0.2); later minor versions are fine.
- Browsers: any current Chrome, Edge, Safari or Firefox (the CSS uses `min()`, `calc()` with custom properties, and
  the `inert` attribute).
- Create and run (create-vite 9 is interactive unless you pass `--no-interactive`):
  ```bash
  npm create vite@latest glass-menu -- --template react-ts --no-interactive
  cd glass-menu
  npm install
  npm run dev
  ```
  `npm run dev` serves on Vite's default port (5173) unless you pass another.
- Folder layout:
  ```
  index.html                        title, description, empty favicon, Google Fonts link
  src/main.tsx                      renders <App /> in <StrictMode>, imports tokens.css then global.css
  src/App.tsx                       renders <GlassMenu />
  src/styles/tokens.css             every static design token                   (given below in full)
  src/styles/global.css             reset, base and button styles               (given below in full)
  src/lib/geometry.ts               the menu's measurements                     (given below in full)
  src/lib/motion.ts                 every motion number                         (given below in full)
  src/lib/palette.ts                the colours that change every frame          (given below in full)
  src/lib/ease.ts                   clamp, lerp and the two easings              (given below in full)
  src/lib/lens.ts                   the lens's barrel distortion                 (given below in full)
  src/lib/menu.ts                   the simulation, stepped once per frame       (given below in full)
  src/lib/controller.ts             clicks, keys, frame loop, per-frame DOM writes (given below in full)
  src/components/GlassMenu.tsx      the page, stage and halo                    (given below in full, + .module.css)
  src/components/Sheet.tsx          the button / sheet and its three lines       (given below in full, + .module.css)
  src/components/Items.tsx          close button, items, numbers, filament       (given below in full, + .module.css)
  src/components/Lens.tsx           the liquid-glass lens, as SVG                (given below in full, + .module.css)
  src/components/Cross.tsx          the close cross                             (given below in full, + .module.css)
  ```
  Every file in this layout is given below in full: copy them exactly.
- Delete the scaffold's leftovers that aren't in this layout (`App.css`, `index.css`, `src/assets/`, the sample icons
  in `public/`, and `public/` itself once it's empty). Replace the scaffold's `App.tsx` and `main.tsx` wholesale
  (everything here uses named exports). Keep its `README.md`, `.gitignore`, `vite.config.ts` and lint config. The
  scaffold's `tsconfig.app.json` has no `strict`: add `"strict": true` to its `compilerOptions`, and keep its other
  settings (`verbatimModuleSyntax`, `noUnusedLocals`, `erasableSyntaxOnly`…; the given files already follow them).
- `index.html` (replace the scaffold's):
  ```html
  <!doctype html>
  <html lang="en">
    <head>
      <meta charset="UTF-8" />
      <meta name="viewport" content="width=device-width, initial-scale=1.0" />
      <title>Glass Menu — Frosted-glass burger menu</title>
      <meta
        name="description"
        content="A burger button that grows into a frosted-glass menu: its lines become the separators, and a small liquid-glass lens marks the active item."
      />
      <link rel="icon" href="data:," />
      <link rel="preconnect" href="https://fonts.googleapis.com" />
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
      <link
        rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Geist:wght@300;400&family=Geist+Mono:wght@400&display=swap"
      />
    </head>
    <body>
      <div id="root"></div>
      <script type="module" src="/src/main.tsx"></script>
    </body>
  </html>
  ```
- `src/main.tsx`:
  ```tsx
  import { StrictMode } from "react";
  import { createRoot } from "react-dom/client";
  import { App } from "./App";
  import "./styles/tokens.css";
  import "./styles/global.css";

  createRoot(document.getElementById("root")!).render(
    <StrictMode>
      <App />
    </StrictMode>,
  );
  ```
- `src/App.tsx`:
  ```tsx
  import { GlassMenu } from "./components/GlassMenu";

  export function App() {
    return <GlassMenu />;
  }
  ```
- Keep `<StrictMode>`. In development it mounts, unmounts and re-mounts the component: the controller below is
  created in an effect and its cleanup cancels the frame loop and removes every listener, so there is only ever one
  loop running.
- **How the animation reaches the page.** React renders the structure once and never re-renders. `controller.ts`
  steps the simulation every animation frame and writes the result straight to the DOM: positions and sizes as
  unitless custom properties in design px (`--x`, `--y`, `--w`, `--h`, `--r`, plus `--a`, `--blur`, `--rise`, `--rim`)
  that the CSS multiplies by `--u`; opacity, `color` and `transform` as style properties; the lens's SVG geometry as
  attributes; `data-in`, `inert`, `aria-expanded` and `aria-current` as attributes. Every write is skipped when its
  value hasn't changed, so the browser only repaints what moved. Never set React state per frame. The controller finds
  the elements by their `data-part` attribute, so keep the `data-part` names exactly as given.

## Design tokens
**Scale.** All sizes are design px of the 1080 × 1080 stage. One design px is `--u`:
```css
--u: calc(min(100vw, 100svh) / 1080);
--stage: calc(1080 * var(--u));
```
So the stage is a square as big as the window's shorter side (u = 1 at a 1080-tall window, 0.833 at 1440 × 900,
0.361 on a 390-wide phone). Every size is `calc(N * var(--u))`, including 1-px edges, blurs and shadows, so the whole
stage scales like one picture. The one exception is the lens: its SVG has the sheet's own `viewBox="0 0 520 580"`,
and its stroke widths and the magnified numbers' 14-px font size are in those units.

**Colours are written in the legacy `rgba(r, g, b, a)` comma syntax on purpose**, including the ones built from
custom properties (`rgba(var(--ink-rgb), var(--a))`) and the strings the controller writes. Chrome rounds legacy
colours the way the original design did; the modern `rgb(r g b / a)` form renders thin edges up to two levels
differently. Don't "modernise" them. The production build's CSS minifier rewrites the static ones as 8-digit hex
(`rgba(255, 255, 255, 0.07)` → `#ffffff12`): that's fine, they render the same; leave the minifier as it is.

**Type.** Geist Light (300) for the items, Geist Mono Regular (400) for the numbers, both from Google Fonts (the
`<link>` in `index.html`). Items: 54 px, letter-spacing −0.035 em, line-height normal, no wrapping. Numbers: 14 px.

**The palette at a glance** (static colours in `tokens.css`, animated ones in `palette.ts`):
| Role | Value |
|---|---|
| Page, the backdrop's outer colour | `#060607` |
| Backdrop light, centre → 62% | `#161618` → `#0a0a0b` |
| Ink (lines, numbers, cross) | `#efede9` (`239, 237, 233`) |
| Item text, dim → lit | `rgb(140, 140, 143)` → `rgb(250, 244, 236)` |
| Glass sheet | white 7% at the top → 1.5% at 55% → 3.5% at the bottom |
| Sheet rim, cold → warm | white 26% → `rgba(255, 230, 200, 0.4)` |
| Lens body, centre → rim | `#2a2a2e` → `#222225` (65%) → `#1d1d20` |
| Lens view: number, cold → warm | `239, 237, 233` → `255, 240, 222` |
| Warm light | filament `#fff6ea`, glows `255 246 232`, `255 214 170`, `255 190 140`; caustic `#fff1df`; halo `255 214 170` at 6% |

`src/styles/tokens.css` (copy exactly):
```css
:root {
  /* Scale: one design px of the 1080 × 1080 stage. The stage fills the window's shorter side. */
  --u: calc(min(100vw, 100svh) / 1080);
  --stage: calc(1080 * var(--u));

  /* Type */
  --font-sans: "Geist", ui-sans-serif, sans-serif;
  --font-mono: "Geist Mono", monospace;
  --ink: #efede9;
  --ink-rgb: 239, 237, 233;

  /* Page and backdrop: a soft light just above the stage's centre, running on to the window's edges */
  --page: #060607;
  --backdrop: radial-gradient(
    calc(756 * var(--u)) calc(648 * var(--u)) at 50% calc(50% - 43.2 * var(--u)),
    #161618 0%,
    #0a0a0b 62%,
    var(--page) 100%
  );

  /* The warm halo behind the open menu, lit with the glow */
  --halo-x: calc(180 * var(--u));
  --halo-y: calc(200 * var(--u));
  --halo-w: calc(720 * var(--u));
  --halo-h: calc(680 * var(--u));
  --halo: radial-gradient(closest-side, rgba(255, 214, 170, 0.06), rgba(255, 214, 170, 0));

  /* The sheet: frosted glass, from the round button to the open menu. Its top rim warms with the glow (palette.ts). */
  --glass: linear-gradient(
    180deg,
    rgba(255, 255, 255, 0.07),
    rgba(255, 255, 255, 0.015) 55%,
    rgba(255, 255, 255, 0.035)
  );
  --glass-rim: calc(1.5 * var(--u));
  --glass-edges: inset 0 calc(-1 * var(--u)) 0 rgba(255, 255, 255, 0.08),
    inset 0 0 0 var(--u) rgba(255, 255, 255, 0.08),
    inset 0 calc(24 * var(--u)) calc(46 * var(--u)) calc(-26 * var(--u)) rgba(0, 0, 0, 0.85);

  /* The menu's box on the stage (the open sheet), and its rows */
  --sheet-x: calc(280 * var(--u));
  --sheet-y: calc(250 * var(--u));
  --sheet-w: calc(520 * var(--u));
  --sheet-h: calc(580 * var(--u));
  --item-x: calc(56 * var(--u));
  --item-h: calc(110 * var(--u));
  --item-size: calc(54 * var(--u));
  --item-weight: 300;
  --item-tracking: -0.035em;
  --number-right: calc(58 * var(--u));
  --number-size: calc(14 * var(--u));

  /* Lines: the burger, the separators and the cross */
  --line-radius: var(--u);
  --cross-y: calc(305 * var(--u));
  --cross-h: calc(2 * var(--u));
  --cross: rgba(239, 237, 233, 0.85);
  --close-inset: calc(20 * var(--u));
  --close-d: calc(72 * var(--u));

  /* The lens (its shapes are in the sheet's own 520 × 580 SVG space) */
  --lens-body-1: #2a2a2e;
  --lens-body-2: #222225;
  --lens-body-3: #1d1d20;
  --lens-edge: #000;
  --lens-hairline: #efede9;
  --caustic: #fff1df;
  --highlight: #fff;

  /* The warm filament beside the active row */
  --filament-x: calc(30 * var(--u));
  --filament-w: calc(2 * var(--u));
  --filament-h: calc(44 * var(--u));
  --filament-radius: var(--u);
  --filament: #fff6ea;
  --filament-shine: 0 0 calc(4 * var(--u)) rgba(255, 246, 232, 0.95),
    0 0 calc(14 * var(--u)) calc(2 * var(--u)) rgba(255, 214, 170, 0.55),
    0 0 calc(34 * var(--u)) calc(6 * var(--u)) rgba(255, 190, 140, 0.22);

  /* Keyboard focus */
  --focus: rgba(255, 255, 255, 0.55);
  --focus-width: calc(2 * var(--u));
  --focus-offset: calc(6 * var(--u));
  --focus-radius: calc(14 * var(--u));
}
```

`src/styles/global.css` (copy exactly). The `button` rules strip the browser's button look (border, background, its
own font and colour) so the three kinds of buttons here render exactly like plain boxes:
```css
*,
*::before,
*::after {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
}

html,
body {
  height: 100%;
  overflow: hidden;
  background: var(--page);
}

body {
  font-family: var(--font-sans);
  -webkit-font-smoothing: antialiased;
  color: var(--ink);
}

button {
  appearance: none;
  border: 0;
  background: none;
  font: inherit;
  color: inherit;
  cursor: pointer;
  outline: none;
  -webkit-tap-highlight-color: transparent;
}
```

## Assets
No images, videos or icons: every surface is a CSS gradient or shadow, and the lens is an inline SVG. Fonts: Geist
(300, 400) and Geist Mono (400) from Google Fonts, linked in `index.html` (SIL Open Font License). The page doesn't
wait for them: the items only appear 1.55 s after the first animation frame, by which time they have loaded.

## Layout — section by section
Everything sits on the stage, in this paint order: halo, sheet (the button), the three lines, the menu content
(close button, items, numbers, filament), the lens, the cross. Coordinates are stage px unless marked "in the sheet"
(the open sheet's box, from (280, 250)). A position "at (x, y)" is a box's top-left corner unless it says
"centred".

### 1. Page, stage and halo (`GlassMenu.tsx`)
- `<main>` (`.page`) is fixed over the whole window and paints the backdrop: an elliptical light 756 × 648 design px
  (radii), centred horizontally and 43.2 design px above the window's centre, fading `#161618` → `#0a0a0b` (62%) →
  `#060607`. Because it's placed in stage units from the window's centre, inside the stage it is exactly the 1080
  design and outside it (wide or tall windows) it runs on to the window's edges with no seam.
- The **stage** is the 1080 × 1080 square centred in the window. It paints the same backdrop again (so the halo blends
  onto it exactly as in the original) and clips its content (`overflow: hidden`).
- **Halo**: an ellipse at (180, 200), 720 × 680, `radial-gradient(closest-side, rgba(255, 214, 170, 0.06), …0)`; its
  opacity follows the glow in steps of 0.02.

`src/components/GlassMenu.tsx` (copy exactly):
```tsx
import { useEffect, useRef } from "react";
import { mountGlassMenu } from "../lib/controller";
import { Cross } from "./Cross";
import { Items } from "./Items";
import { Lens } from "./Lens";
import { Sheet } from "./Sheet";
import styles from "./GlassMenu.module.css";

export function GlassMenu() {
  const stageRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const stage = stageRef.current;
    if (!stage) return;
    return mountGlassMenu(stage);
  }, []);

  return (
    <main className={styles.page}>
      <div ref={stageRef} className={styles.stage}>
        <div data-part="halo" className={styles.halo} />
        <Sheet />
        <Items />
        <Lens />
        <Cross />
      </div>
    </main>
  );
}
```

`src/components/GlassMenu.module.css` (copy exactly):
```css
.page {
  position: fixed;
  inset: 0;
  overflow: hidden;
  background: var(--backdrop);
}

.stage {
  position: absolute;
  left: calc(50% - var(--stage) / 2);
  top: calc(50% - var(--stage) / 2);
  width: var(--stage);
  height: var(--stage);
  overflow: hidden;
  /* the same backdrop again, so the halo blends onto it exactly as on the original's stage */
  background: var(--backdrop);
}

.halo {
  position: absolute;
  left: var(--halo-x);
  top: var(--halo-y);
  width: var(--halo-w);
  height: var(--halo-h);
  border-radius: 50%;
  background: var(--halo);
  opacity: 0;
}
```

### 2. The button and the sheet (`Sheet.tsx`)
One `<button>` is both: closed, a 152-px circle at (464, 464) (radius 76); open, the 520 × 580 sheet at (280, 250),
radius 48. In between, its width, height and radius are interpolated around the same centre (540, 540). Its glass is
the vertical frosted gradient; its edges are inset shadows: a 1.5-px top rim (white 26%, warming to
`rgba(255, 230, 200, 0.4)` with the glow, written per frame as `--rim`), a 1-px bottom rim and a 1-px all-round edge
(white 8% each), and a dark shade under the top edge (`inset 0 24 46 −26`, black 85%). It is the menu button for
assistive technology (`aria-label="Menu"`, `aria-expanded`, `aria-controls` the items); while the menu is open it is
`inert`, so clicking the open sheet does nothing and shows no pointer.

The **three lines** are siblings drawn over it. Closed they are the burger: 42 × 2.4, 13 px apart around the centre,
ink at 85%. Open they are the separators: as wide as the sheet less 40 on each side (440), 1 px tall, ink at 12%, at
230, 340 and 450 in the sheet. In between, each line's y runs from its burger spot to its separator spot *on the
growing sheet* (`top + 230 × h / 580`…), its length, thickness and alpha are interpolated, and it stays centred. Each
line is placed 1 px above its centre line (`y − 1`) and has a 1-px radius. They take no clicks.

`src/components/Sheet.tsx` (copy exactly):
```tsx
import type { CSSProperties } from "react";
import { BURGER_GAP, CY, LINE_LIFT, SEPARATORS } from "../lib/geometry";
import styles from "./Sheet.module.css";

// The button and the glass sheet it grows into (one element), and its three burger lines, which become the
// separators between the rows. The controller sizes and places them every frame.

export function Sheet() {
  return (
    <>
      <button
        type="button"
        data-part="sheet"
        className={styles.sheet}
        aria-label="Menu"
        aria-expanded="false"
        aria-controls="glass-menu-items"
      />
      {SEPARATORS.map((y, i) => (
        <div
          key={y}
          data-part="line"
          className={styles.line}
          style={{ "--y": CY + (i - 1) * BURGER_GAP - LINE_LIFT } as CSSProperties}
        />
      ))}
    </>
  );
}
```

`src/components/Sheet.module.css` (copy exactly):
```css
.sheet {
  /* Written every frame by the controller (design px, and the rim's colour); these are the closed button. */
  --x: 464;
  --y: 464;
  --w: 152;
  --h: 152;
  --r: 76;
  --rim: rgba(255, 255, 255, 0.26);

  position: absolute;
  left: calc(var(--x) * var(--u));
  top: calc(var(--y) * var(--u));
  width: calc(var(--w) * var(--u));
  height: calc(var(--h) * var(--u));
  border-radius: calc(var(--r) * var(--u));
  background: var(--glass);
  box-shadow: inset 0 var(--glass-rim) 0 var(--rim), var(--glass-edges);
}

.sheet:focus-visible {
  outline: var(--focus-width) solid var(--focus);
  outline-offset: var(--focus-offset);
}

.line {
  /* Written every frame; the defaults are the burger on the closed button (--y is set per line). */
  --x: 519;
  --w: 42;
  --h: 2.4;
  --a: 0.85;

  position: absolute;
  left: calc(var(--x) * var(--u));
  top: calc(var(--y) * var(--u));
  width: calc(var(--w) * var(--u));
  height: calc(var(--h) * var(--u));
  border-radius: var(--line-radius);
  background: rgba(var(--ink-rgb), var(--a));
  pointer-events: none;
}
```

### 3. The menu content (`Items.tsx`)
A `<nav aria-label="Main">` over the open sheet's box (280, 250, 520 × 580), taking no clicks itself. It is
`inert` while the menu is closed (`open` = 0), so nothing hidden on the closed button can be clicked or focused; from
the first frame of an opening it is live again, so an item still fading in already takes a click (as in the
original). In it (positions in the sheet):
- **Close button**: a 72-px circle 20 px in from the top-right corner (so centred on the cross at (464, 56) in the
  sheet), transparent, `aria-label="Close menu"`. The cross itself is drawn on top of everything (section 5).
- **Items**: four `<button>`s at x 56, rows 110 tall from y 120 (120, 230, 340, 450), text vertically centred in the
  row, Geist Light 54, tracking −0.035 em, transform origin at their left middle. Each rises in with opacity 0 → 1,
  a blur 6 → 0 px and a 12 → 0 px lift; once 99% in, the blur and the lift are dropped entirely (`data-in`, so no
  `filter` is left on finished text; Contact never gets there, see Motion → Items). Colour: `rgb(140, 140, 143)`, brightening to `rgb(250, 244, 236)` with the
  row's nearness to the lens times the glow. The selected one has `aria-current="true"`.
- **Numbers**: `01`–`04` in Geist Mono 14, 58 px from the right edge, top at the row's top + 46; ink at
  30% + 55% × the row's nearness to the lens. They fade in (no blur) a little after their item. Hidden from
  assistive technology (the lens shows them).
- **Filament**: a 2 × 44 warm bar (`#fff6ea`, radius 1) at x 30, centred on the lens's y, with a three-step warm glow
  (`--filament-shine`); its opacity is the glow × the lens's appearance.
Keyboard focus rings (only for `:focus-visible`, so never after a mouse click): a 2-px white 55% outline 6 px
outside the button's edge; around the close button's circle; and a rounded box (radius 14) around an item's text
(24 px in from the row's top and bottom, 12 px out on the sides).

`src/components/Items.tsx` (copy exactly):
```tsx
import { Fragment, type CSSProperties } from "react";
import { ITEMS, NUMBER_Y, row } from "../lib/geometry";
import styles from "./Items.module.css";

// What the open sheet holds, laid out in its 520 × 580 box: the close button (its cross is drawn on top, in
// Cross.tsx), the four items with their numbers, and the warm filament beside the active row. Inert while the menu
// is closed, so nothing hidden on the closed button can be clicked or focused.

export function Items() {
  return (
    <nav id="glass-menu-items" data-part="content" className={styles.content} aria-label="Main" inert>
      <button type="button" data-part="close" className={styles.close} aria-label="Close menu" />
      {ITEMS.map((label, k) => (
        <Fragment key={label}>
          <button
            type="button"
            data-part="item"
            className={styles.item}
            style={{ "--y": row(k) } as CSSProperties}
            aria-current={k === 0 ? "true" : undefined}
          >
            {label}
          </button>
          <span
            data-part="number"
            className={styles.number}
            style={{ "--y": row(k) + NUMBER_Y } as CSSProperties}
            aria-hidden="true"
          >
            {`0${k + 1}`}
          </span>
        </Fragment>
      ))}
      <div data-part="filament" className={styles.filament} />
    </nav>
  );
}
```

`src/components/Items.module.css` (copy exactly):
```css
.content {
  position: absolute;
  left: var(--sheet-x);
  top: var(--sheet-y);
  width: var(--sheet-w);
  height: var(--sheet-h);
  pointer-events: none;
}

.close {
  position: absolute;
  right: var(--close-inset);
  top: var(--close-inset);
  width: var(--close-d);
  height: var(--close-d);
  border-radius: 50%;
  pointer-events: auto;
}

.close:focus-visible {
  outline: var(--focus-width) solid var(--focus);
}

.item {
  /* --y is the row's top (set per item); the rest are written every frame and start hidden. */
  --blur: 6;
  --rise: 12;

  position: absolute;
  left: var(--item-x);
  top: calc(var(--y) * var(--u));
  height: var(--item-h);
  display: flex;
  align-items: center;
  font-size: var(--item-size);
  font-weight: var(--item-weight);
  letter-spacing: var(--item-tracking);
  white-space: nowrap;
  color: rgb(140, 140, 143);
  opacity: 0;
  filter: blur(calc(var(--blur) * var(--u)));
  transform: translateY(calc(var(--rise) * var(--u)));
  transform-origin: 0 50%;
  pointer-events: auto;
}

.item[data-in] {
  filter: none;
  transform: none;
}

.item:focus-visible::after {
  content: "";
  position: absolute;
  inset: calc(24 * var(--u)) calc(-12 * var(--u));
  border: var(--focus-width) solid var(--focus);
  border-radius: var(--focus-radius);
}

.number {
  /* --y is the number's top (set per number); --a is written every frame. */
  --a: 0.3;

  position: absolute;
  right: var(--number-right);
  top: calc(var(--y) * var(--u));
  font-family: var(--font-mono);
  font-size: var(--number-size);
  color: rgba(var(--ink-rgb), var(--a));
  opacity: 0;
}

.filament {
  /* Written every frame: the top (centred on the lens) and the opacity (the glow). */
  --y: 153;

  position: absolute;
  left: var(--filament-x);
  top: calc(var(--y) * var(--u));
  width: var(--filament-w);
  height: var(--filament-h);
  border-radius: var(--filament-radius);
  background: var(--filament);
  box-shadow: var(--filament-shine);
  opacity: 0;
}
```

### 4. The lens (`Lens.tsx`)
An SVG over the sheet's box with `viewBox="0 0 520 580"` (so its units are the sheet's px), visible overflow, no
clicks, hidden from assistive technology. One group, shown (opacity 1) once the lens has appeared past 1%, holds, in
this order:
1. **Body**: the lens outline filled with a dark radial gradient (centre 50% / 42%, radius 60%: `#2a2a2e`,
   `#222225` at 65%, `#1d1d20`). It is opaque: it hides the real number under it.
2. **Inside the outline** (one `clipPath` with the same outline): the four numbers again (`text-anchor: middle`,
   `dominant-baseline: central`, Geist Mono 14) and three 110 × 1 ink rects at x 400 (the separators), each placed
   and squeezed by the lens; then a 10-px black stroke at 22% along the outline (only its inner half shows: a dark
   inner edge); then the caustic, a 32 × 8 ellipse `#fff1df` low on the right, alpha 0.22 × glow × appearance.
3. **Rim**: the outline stroked 1.2 px with a vertical white gradient (75% → 12% at 45% → 35%).
4. **Highlight**: a white ellipse at 90%, 22 × 9 at full size, up-left of the centre, turned −28°.
The outline is an ellipse at x 455 in the sheet, on the lens's y, radius 40 at rest (geometry in Motion). The `url()`
references stay as SVG attributes; the ids are prefixed `glass-menu-` because they live in the page's single id
space.

`src/components/Lens.tsx` (copy exactly):
```tsx
import { ITEMS, SEPARATORS } from "../lib/geometry";
import styles from "./Lens.module.css";

// The small liquid-glass lens over the numbers, drawn in the sheet's own 520 × 580 space: a dark glass body, what it
// magnifies (the numbers and separators under it, clipped to its outline), a dark inner edge, a warm caustic, a
// gradient rim and a highlight. The controller writes every shape's geometry each frame; here they're only declared.
// The ids are prefixed because they live in the page's single id space.

export function Lens() {
  return (
    <svg className={styles.lens} viewBox="0 0 520 580" aria-hidden="true">
      <defs>
        <clipPath id="glass-menu-lens-clip">
          <path data-part="lens-clip" />
        </clipPath>
        <linearGradient id="glass-menu-lens-rim" x1={0} x2={0} y1={0} y2={1}>
          <stop className={styles.rimStop} stopOpacity={0.75} />
          <stop className={styles.rimStop} offset={0.45} stopOpacity={0.12} />
          <stop className={styles.rimStop} offset={1} stopOpacity={0.35} />
        </linearGradient>
        <radialGradient id="glass-menu-lens-body" cx={0.5} cy={0.42} r={0.6}>
          <stop className={styles.body1} />
          <stop className={styles.body2} offset={0.65} />
          <stop className={styles.body3} offset={1} />
        </radialGradient>
      </defs>
      <g data-part="lens" className={styles.group}>
        <path data-part="lens-body" fill="url(#glass-menu-lens-body)" />
        <g clipPath="url(#glass-menu-lens-clip)">
          <g>
            {ITEMS.map((label, k) => (
              <text
                key={label}
                data-part="lens-number"
                className={styles.number}
                textAnchor="middle"
                dominantBaseline="central"
                x={0}
                y={0}
              >
                {`0${k + 1}`}
              </text>
            ))}
            {SEPARATORS.map((y) => (
              <rect key={y} data-part="lens-hairline" className={styles.hairline} x={400} width={110} height={1} />
            ))}
          </g>
          <path data-part="lens-edge" className={styles.edge} />
          <ellipse data-part="caustic" className={styles.caustic} rx={16} ry={4} />
        </g>
        <path data-part="lens-rim" className={styles.rim} stroke="url(#glass-menu-lens-rim)" />
        <ellipse data-part="highlight" className={styles.highlight} />
      </g>
    </svg>
  );
}
```

`src/components/Lens.module.css` (copy exactly):
```css
.lens {
  position: absolute;
  left: var(--sheet-x);
  top: var(--sheet-y);
  width: var(--sheet-w);
  height: var(--sheet-h);
  overflow: visible;
  pointer-events: none;
}

/* Shown (1) once the lens has started to appear; written every frame. */
.group {
  opacity: 0;
}

.body1 {
  stop-color: var(--lens-body-1);
}

.body2 {
  stop-color: var(--lens-body-2);
}

.body3 {
  stop-color: var(--lens-body-3);
}

.rimStop {
  stop-color: var(--highlight);
}

/* Sizes below are in the SVG's own units (the viewBox scales them with the stage). */
.number {
  font-family: var(--font-mono);
  font-size: 14px;
}

.hairline {
  fill: var(--lens-hairline);
}

.edge {
  fill: none;
  stroke: var(--lens-edge);
  stroke-opacity: 0.22;
  stroke-width: 10px;
}

.caustic {
  fill: var(--caustic);
}

.rim {
  fill: none;
  stroke-width: 1.2px;
}

.highlight {
  fill: var(--highlight);
  opacity: 0.9;
}
```

### 5. The cross (`Cross.tsx`)
Two 2-px ink strokes (85%, radius 1) centred on (744, 306) on the stage, drawn last. As the sheet settles they grow
from 0 to 24 px long, turn from 0 to +45° (the first) and −45° (the second), and fade in, all with one eased value. They take no clicks (the
close button under them does).

`src/components/Cross.tsx` (copy exactly):
```tsx
import styles from "./Cross.module.css";

// The close cross: two strokes that grow from nothing and turn +45° (the first) and −45° (the second) as the sheet
// settles. Drawn on top of everything; the close button under it (Items.tsx) takes the clicks.

export function Cross() {
  return (
    <>
      <div data-part="cross" className={styles.stroke} />
      <div data-part="cross" className={styles.stroke} />
    </>
  );
}
```

`src/components/Cross.module.css` (copy exactly):
```css
.stroke {
  /* Written every frame (design px): the stroke's left edge and length; it turns and fades in with them. */
  --x: 744;
  --w: 0;

  position: absolute;
  left: calc(var(--x) * var(--u));
  top: var(--cross-y);
  width: calc(var(--w) * var(--u));
  height: var(--cross-h);
  border-radius: var(--line-radius);
  background: var(--cross);
  opacity: 0;
  pointer-events: none;
}
```

### 6. Phones and other screens
Nothing changes but the scale. On a phone in portrait the stage is the screen's width (390 × 390 on a 390 × 844
phone, centred vertically) and the backdrop runs on above and below it; on a wide desktop the stage is the window's
height, centred, with the backdrop running on to the sides. No scrolling at any size. Taps work like clicks.

## Motion
### What moves, and what drives it
The simulation (`menu.ts`) runs once per animation frame with `t` = the frame timestamp in seconds (`now / 1000`,
straight from `requestAnimationFrame`); the loop counts from the first frame. Its frame step is the time since the
last frame, capped at 0.05 s (1/60 s on the first frame).
| Behaviour | Trigger | What happens |
|---|---|---|
| Idle loop | no click or key for 6 s (and from the start) | phase `k = (t − start) % 10`: open for 0.9 < k < 8.0; the lens on Work until 3.4, Studio until 5.0, Journal until 6.6, then Work; Work whenever closed |
| Open | click (or Enter / Space) on the button | `open` = 1 (only while closed); holds the loop off for 6 s |
| Choose | click (or Enter / Space) on an item | the chosen row; holds the loop off for 6 s. Items don't open or close anything |
| Close | click on the cross, or Escape while open | `open` = 0; holds the loop off for 6 s |
| Any key | keydown anywhere | holds the loop off for 6 s. After that the loop's own phase takes over again (it may open, close or move the lens at once) |
| Sheet progress `pp` | `open` | runs linearly 0 → 1 in 1.3 s while open, 1 → 0 in 1.05 s while closed; reverses mid-way at once |
| Sheet and lines | `pp` | `o = easeInOut(min(1, pp / 0.72))` (cubic): size, radius and lines; done at 0.94 s of an opening |
| Cross | `pp` | `easeInOut((pp − 0.62) / 0.3)`, clamped: 0.81 → 1.20 s of an opening |
| Items | `pp` | item k: `easeInOut((pp − 0.5 − 0.07k) / 0.34)`; Work 0.65 → 1.09 s, Contact 0.92 → (never quite: it stops at 98.7% with a 0.1-px blur when fully open; that's the original timing, keep it) |
| Numbers | `pp` | number k: `easeInOut((pp − 0.58 − 0.07k) / 0.3)` (04 stops at 89%, as designed) |
| Lens appears | `pp` passes 0.82 while open (1.07 s into an opening) | a spring to 1 (k 90, damping 14): half-way in 0.15 s, full size by about 0.33 s; size = 40 × (0.2 + 0.8 × easeOut(appearance clamped to 1)). The spring itself overshoots 1.8% at 0.5 s: the size doesn't (it's clamped), but the rows' nearness uses the raw value, so for a moment the lit row can pass `ITEM_LIT` by a hair (as in the original) |
| Lens leaves | closing, or open with `pp` ≤ 0.82 | appearance = min(itself, easeInOut((pp − 0.78) / 0.2)): it shrinks away in the first 0.23 s of a closing; once under 0.02 (and closed) it waits on Work |
| Lens glide | the chosen row changes | its y springs to the row's middle (k 150, damping 23): half-way in 0.13 s, no overshoot, within 1 px from about 0.53 s. Speed shrinks it (up to 12%, 0.025% per px/s) and stretches it along the path (up to 10%, 0.018% per px/s; 60% of that off its width) |
| Glow | `open` | eases to 1 at rate 2.4/s (90% after 0.95 s) or to 0 at 6/s (10% after 0.37 s); snaps within 0.004. Drives the lit item, the filament, the caustic, the lens's warm numbers; the rim and halo follow it in steps of 0.02 |
| Nearness | the lens's y | a row is near by `clamp(1 − |lensY − rowMiddle| / 110) × appearance` |

### The lens's view
For something at y in the sheet, `u = (y − lensY) / R` (R = the lens's radius this frame, at least 1); only
`|u| < 1` is drawn, the rest gets `opacity="0"` and keeps its last geometry. With power P = 1.75:
- it is seen at `lensY + R × W(u)`, where `W(u) = sign(u) × (1 − (1 − |u|)^P)`: spread apart in the middle, squeezed
  towards the rim, and `W(±1) = ±1`, so it meets the real numbers at the edge (no flip);
- a number is drawn `1.75 × 0.92` wide and `D(u) × 0.92` tall, `D(u) = P × (1 − |u|)^(P − 1)` clamped to 0.15 … 1.75;
- it fades over the outer 18% of the radius; a number's alpha is `0.45 + 0.5 × (1 − |u|)` and its colour warms from
  ink to `255, 240, 222` with `(1 − |u|) × glow`; the separators show at 12%.
Three rules, exactly as `controller.ts` does it: the numeric attributes (`opacity`, `y`, `cx`, `cy`, `rx`, `ry`)
are rounded to two decimals; the outline path's numbers are written with `toFixed(2)`; the `transform` and `fill`
strings carry the numbers at full precision (long decimals like `translate(455 235.123456789)` are intended).

### `src/lib/geometry.ts` (copy exactly)
```ts
// The menu's measurements, in design px of the 1080 × 1080 stage (the matching CSS sizes are in tokens.css and the
// module CSS). The button sits at the stage's centre and the sheet opens around it.

/** The stage's centre: the button's and the open sheet's. */
export const CX = 540;
export const CY = 540;
/** The closed button's radius. */
export const BUTTON_R = 76;

/** The open sheet: its box on the stage and its corner radius. Items, numbers and the lens are laid out in this box. */
export const SHEET_X = 280;
export const SHEET_Y = 250;
export const SHEET_W = 520;
export const SHEET_H = 580;
export const SHEET_R = 48;

/** The items, top to bottom. */
export const ITEMS = ["Work", "Studio", "Journal", "Contact"] as const;
/** Item k's row in the sheet: ROW_H tall from row(k); its middle is ROW_MID below its top. */
export const ROW_TOP = 120;
export const ROW_H = 110;
export const ROW_MID = 55;
export const row = (k: number) => ROW_TOP + k * ROW_H;
/** Each row's number: its top, below the row's top. */
export const NUMBER_Y = 46;

/** The separators between the rows, from the sheet's top: where the three burger lines end up. */
export const SEPARATORS = [230, 340, 450] as const;
/** The burger lines on the closed button: spacing, length and thickness. */
export const BURGER_GAP = 13;
export const BURGER_W = 42;
export const BURGER_H = 2.4;
/** The separators: as long as the sheet is wide less SEPARATOR_INSET (both sides together), SEPARATOR_H thick. */
export const SEPARATOR_INSET = 80;
export const SEPARATOR_H = 1;
/** Lines are placed this far above their centre line (half the 2-px line they were drawn as). */
export const LINE_LIFT = 1;

/** The close cross: its centre is CROSS_INSET in from the sheet's top-right corner; two strokes CROSS_LEN long, turned ±CROSS_TURN°. */
export const CROSS_INSET = 56;
export const CROSS_LEN = 24;
export const CROSS_TURN = 45;

/** The lens over the numbers: its centre's x in the sheet and its radius at rest. */
export const LENS_X = 455;
export const LENS_R = 40;
/** Its highlight: an ellipse HIGHLIGHT_RX × HIGHLIGHT_RY (at full size), up-left of the centre by these fractions of the radius, turned HIGHLIGHT_TURN°. */
export const HIGHLIGHT_X = 0.42;
export const HIGHLIGHT_Y = 0.58;
export const HIGHLIGHT_RX = 11;
export const HIGHLIGHT_RY = 4.5;
export const HIGHLIGHT_TURN = -28;
/** Its caustic, a warm sliver on the lower rim: right of and below the centre by these fractions of the radius. */
export const CAUSTIC_X = 0.18;
export const CAUSTIC_Y = 0.78;

/** The warm filament beside the active row: its height (it's centred on the lens). */
export const FILAMENT_H = 44;
```

### `src/lib/motion.ts` (copy exactly)
```ts
// Every motion number of the menu. Times in seconds, rates per second, distances in design px.

/** Left alone, the menu plays a LOOP-second loop: open from LOOP_OPEN to LOOP_CLOSE; the lens moves to Studio at
 *  LOOP_STEPS[0], to Journal at LOOP_STEPS[1] and back to Work at LOOP_STEPS[2]. */
export const LOOP = 10;
export const LOOP_OPEN = 0.9;
export const LOOP_CLOSE = 8.0;
export const LOOP_STEPS = [3.4, 5.0, 6.6] as const;
/** After a click or a key press, the loop takes over again once there has been none for this long. */
export const HAND_BACK = 6;
/** The longest step the simulation takes in one frame. */
export const MAX_DT = 0.05;

/** The sheet's progress runs linearly from 0 (the button) to 1 (open) in OPEN_TIME, and back in CLOSE_TIME. Every
 *  part below is timed on that progress, so closing plays the opening in reverse. */
export const OPEN_TIME = 1.3;
export const CLOSE_TIME = 1.05;
/** The sheet grows and the burger lines spread over the progress 0 … SHEET_END, eased in-out (no bounce). */
export const SHEET_END = 0.72;
/** The cross draws in over CROSS_SPAN of the progress from CROSS_START. */
export const CROSS_START = 0.62;
export const CROSS_SPAN = 0.3;
/** Item k rises in over ITEM_SPAN from ITEM_START + k × ITEM_STAGGER; its number over NUMBER_SPAN from NUMBER_START + k × ITEM_STAGGER. */
export const ITEM_START = 0.5;
export const ITEM_STAGGER = 0.07;
export const ITEM_SPAN = 0.34;
export const NUMBER_START = 0.58;
export const NUMBER_SPAN = 0.3;
/** A rising item starts this blurred and this far down; both are dropped once it's 99% in. */
export const ITEM_BLUR = 6;
export const ITEM_RISE = 12;
export const ITEM_IN = 0.99;

/** The lens appears once the progress passes LENS_IN, on a spring (stiffness, damping). Closing, it shrinks with the
 *  progress from LENS_OUT + LENS_OUT_SPAN down to LENS_OUT; under LENS_GONE it's gone and waits on Work. */
export const LENS_IN = 0.82;
export const LENS_K = 90;
export const LENS_C = 14;
export const LENS_OUT = 0.78;
export const LENS_OUT_SPAN = 0.2;
export const LENS_GONE = 0.02;
/** While it appears it grows from LENS_SEED of its size. */
export const LENS_SEED = 0.2;
/** The lens glides to the chosen row on a soft spring (stiffness, damping). */
export const GLIDE_K = 150;
export const GLIDE_C = 23;
/** At speed (px/s) the lens shrinks by SHRINK per px/s (at most SHRINK_MAX) and stretches along its path by STRETCH
 *  per px/s (at most STRETCH_MAX), narrowing by STRETCH_NARROW of the stretch. */
export const SHRINK = 0.00025;
export const SHRINK_MAX = 0.12;
export const STRETCH = 0.00018;
export const STRETCH_MAX = 0.1;
export const STRETCH_NARROW = 0.6;

/** The lens's power: 1 is flat glass. The number under it is drawn LENS_POWER × NUMBER_ZOOM wide, and squeezed
 *  along the axis by the distortion, never below MIN_SQUEEZE. Shapes fade over the outer RIM_FADE of the radius. */
export const LENS_POWER = 1.75;
export const NUMBER_ZOOM = 0.92;
export const MIN_SQUEEZE = 0.15;
export const RIM_FADE = 0.18;

/** A row brightens as the lens comes within NEAR of its middle. */
export const NEAR = 110;

/** The warm glow eases to 1 at GLOW_IN while the menu is open and to 0 at GLOW_OUT while it closes, and snaps when
 *  within GLOW_SNAP. The sheet's rim and the halo follow it in GLOW_STEPS steps. */
export const GLOW_IN = 2.4;
export const GLOW_OUT = 6;
export const GLOW_SNAP = 0.004;
export const GLOW_STEPS = 50;
```

### `src/lib/palette.ts` (copy exactly)
```ts
// The colours that change every frame, as RGB channels and alphas. The static ones are in tokens.css.

export type RGB = readonly [number, number, number];

/** The sheet's top rim: white at RIM_ALPHA when cold, warm at RIM_WARM_ALPHA with the glow. */
export const RIM_COLD: RGB = [255, 255, 255];
export const RIM_WARM: RGB = [255, 230, 200];
export const RIM_ALPHA = 0.26;
export const RIM_WARM_ALPHA = 0.4;

/** Burger lines and separators: the ink colour (--ink-rgb) at LINE_ALPHA on the button, SEPARATOR_ALPHA on the sheet. */
export const LINE_ALPHA = 0.85;
export const SEPARATOR_ALPHA = 0.12;

/** Item text: dim, or lit when it's the row under the lens and the glow is up. */
export const ITEM_DIM: RGB = [140, 140, 143];
export const ITEM_LIT: RGB = [250, 244, 236];

/** The numbers: the ink colour at NUMBER_ALPHA, + NUMBER_GAIN × how near the lens is. */
export const NUMBER_ALPHA = 0.3;
export const NUMBER_GAIN = 0.55;

/** The number seen through the lens: ink, warming with the glow towards the lens's centre; alpha LENS_INK_ALPHA +
 *  LENS_INK_GAIN × nearness to the centre. The separators through the lens: HAIRLINE_ALPHA. */
export const LENS_INK: RGB = [239, 237, 233];
export const LENS_WARM: RGB = [255, 240, 222];
export const LENS_INK_ALPHA = 0.45;
export const LENS_INK_GAIN = 0.5;
export const HAIRLINE_ALPHA = 0.12;

/** The caustic on the lens's lower rim, at full glow. */
export const CAUSTIC_ALPHA = 0.22;
```

### `src/lib/ease.ts` (copy exactly)
```ts
export const clamp = (v: number, a = 0, b = 1) => Math.min(b, Math.max(a, v));
export const lerp = (a: number, b: number, u: number) => a + (b - a) * u;
/** Cubic ease-out. */
export const easeOut = (u: number) => 1 - Math.pow(1 - u, 3);
/** Cubic ease-in-out. */
export const easeInOut = (u: number) => (u < 0.5 ? 4 * u * u * u : 1 - Math.pow(-2 * u + 2, 3) / 2);
```

### `src/lib/lens.ts` (copy exactly)
```ts
import { LENS_POWER } from "./motion";

// A barrel lens along one axis. u is a point's position across the lens: −1 at one rim, 0 at the centre, 1 at the
// other rim.

/** Where the point is seen, on the same −1 … 1 scale: spread apart in the middle, squeezed towards the rim, and
 *  warp(±1) = ±1, so it meets what's outside at the edge. */
export const warp = (u: number) => Math.sign(u) * (1 - Math.pow(1 - Math.min(1, Math.abs(u)), LENS_POWER));

/** How much a thin shape at u is stretched along the axis: LENS_POWER at the centre, falling to 0 at the rim. */
export const stretch = (u: number) => LENS_POWER * Math.pow(1 - Math.min(0.999, Math.abs(u)), LENS_POWER - 1);
```

### `src/lib/menu.ts` (copy exactly)
Keep every expression in this order: floating-point results depend on it, and the given order reproduces the
original design frame for frame.
```ts
import { clamp, easeInOut } from "./ease";
import { ROW_MID, row } from "./geometry";
import {
  CLOSE_TIME,
  GLIDE_C,
  GLIDE_K,
  GLOW_IN,
  GLOW_OUT,
  GLOW_SNAP,
  HAND_BACK,
  LENS_C,
  LENS_GONE,
  LENS_IN,
  LENS_K,
  LENS_OUT,
  LENS_OUT_SPAN,
  LOOP,
  LOOP_CLOSE,
  LOOP_OPEN,
  LOOP_STEPS,
  MAX_DT,
  OPEN_TIME,
} from "./motion";

// The menu as a small simulation, stepped once per animation frame. t is the frame timestamp in seconds.
// Keep the order of every expression: the numbers come out the same as the original's, frame for frame.

export type Spring = { x: number; v: number; k: number; c: number };

const spring = (k: number, c: number): Spring => ({ x: 0, v: 0, k, c });

/** One semi-implicit Euler step of a damped spring towards target. */
function pull(s: Spring, target: number, dt: number) {
  s.v += (s.k * (target - s.x) - s.c * s.v) * dt;
  s.x += s.v * dt;
}

export type Menu = {
  /** Where the menu is going: 1 open, 0 closed. */
  open: number;
  /** The chosen item, 0 … 3. */
  sel: number;
  /** The sheet's progress: 0 the round button … 1 open, linear in time. */
  pp: number;
  /** How far the lens has appeared, 0 … 1 (a spring while it appears). */
  lens: Spring;
  /** The lens's centre: y in the sheet, gliding to the chosen row on a spring. */
  head: Spring;
  /** The warm glow, 0 … 1. */
  glow: number;
  /** True from a click or key press until HAND_BACK seconds without one; lastUser is when it was. */
  user: boolean;
  lastUser: number;
  /** The first frame's and the last frame's time, null before the first frame. */
  start: number | null;
  last: number | null;
};

export function createMenu(): Menu {
  return {
    open: 0,
    sel: 0,
    pp: 0,
    lens: spring(LENS_K, LENS_C),
    head: spring(GLIDE_K, GLIDE_C),
    glow: 0,
    user: false,
    lastUser: -9,
    start: null,
    last: null,
  };
}

/** Advances the menu to time t. Under reduced motion there's no loop, and the sheet and the lens jump. */
export function step(m: Menu, t: number, reduced: boolean) {
  if (m.start === null) m.start = t;
  const dt = m.last === null ? 1 / 60 : Math.min(MAX_DT, t - m.last);
  m.last = t;

  // left alone, the loop drives the menu
  if (!reduced && (!m.user || t - m.lastUser > HAND_BACK)) {
    m.user = false;
    const k = (t - m.start) % LOOP;
    m.open = k > LOOP_OPEN && k < LOOP_CLOSE ? 1 : 0;
    m.sel = k < LOOP_STEPS[0] ? 0 : k < LOOP_STEPS[1] ? 1 : k < LOOP_STEPS[2] ? 2 : 0;
    if (!m.open) m.sel = 0;
  }

  m.pp = reduced ? m.open : clamp(m.pp + ((m.open ? 1 : -1) * dt) / (m.open ? OPEN_TIME : CLOSE_TIME));

  // the lens only exists while the menu is open
  if (reduced) {
    m.lens.x = m.open;
    m.lens.v = 0;
  } else if (m.open && m.pp > LENS_IN) pull(m.lens, 1, dt);
  else {
    m.lens.x = Math.min(m.lens.x, easeInOut(clamp((m.pp - LENS_OUT) / LENS_OUT_SPAN)));
    m.lens.v = 0;
  }
  const target = row(m.sel) + ROW_MID;
  if (reduced) {
    m.head.x = target;
    m.head.v = 0;
  } else pull(m.head, target, dt);
  if (!m.open && m.lens.x < LENS_GONE) {
    m.head.x = row(0) + ROW_MID;
    m.head.v = 0;
  }

  m.glow += ((m.open ? 1 : 0) - m.glow) * Math.min(1, dt * (m.open ? GLOW_IN : GLOW_OUT));
  if (Math.abs(m.glow - (m.open ? 1 : 0)) < GLOW_SNAP) m.glow = m.open ? 1 : 0;
}

function touch(m: Menu, now: number) {
  m.user = true;
  m.lastUser = now;
}

/** The button: opens the menu (a no-op while it's open). */
export function openMenu(m: Menu, now: number) {
  if (m.open) return;
  touch(m, now);
  m.open = 1;
}

/** The cross or Escape. */
export function closeMenu(m: Menu, now: number) {
  touch(m, now);
  m.open = 0;
}

/** An item: the lens glides to it. */
export function choose(m: Menu, k: number, now: number) {
  touch(m, now);
  m.sel = k;
}

/** Any other key press: holds the loop off like a click. */
export const hold = touch;
```

### `src/lib/controller.ts` (copy exactly)
`draw()` follows the original's order too. `sync()` keeps the buttons in step with the menu: when it opens, the
content stops being inert and, if the button had focus, focus moves to the chosen item before the button becomes
inert; when it closes, focus on anything inside the content moves back to the button. A focus move after a mouse
click shows no ring (`:focus-visible` follows the last input).
```ts
import { clamp, easeInOut, easeOut, lerp } from "./ease";
import {
  BURGER_GAP,
  BURGER_H,
  BURGER_W,
  BUTTON_R,
  CAUSTIC_X,
  CAUSTIC_Y,
  CROSS_INSET,
  CROSS_LEN,
  CROSS_TURN,
  CX,
  CY,
  FILAMENT_H,
  HIGHLIGHT_RX,
  HIGHLIGHT_RY,
  HIGHLIGHT_TURN,
  HIGHLIGHT_X,
  HIGHLIGHT_Y,
  LENS_R,
  LENS_X,
  LINE_LIFT,
  ROW_MID,
  SEPARATORS,
  SEPARATOR_H,
  SEPARATOR_INSET,
  SHEET_H,
  SHEET_R,
  SHEET_W,
  SHEET_X,
  row,
} from "./geometry";
import { stretch, warp } from "./lens";
import { choose, closeMenu, createMenu, hold, openMenu, step } from "./menu";
import {
  CROSS_SPAN,
  CROSS_START,
  GLOW_STEPS,
  ITEM_BLUR,
  ITEM_IN,
  ITEM_RISE,
  ITEM_SPAN,
  ITEM_STAGGER,
  ITEM_START,
  LENS_POWER,
  LENS_SEED,
  MIN_SQUEEZE,
  NEAR,
  NUMBER_SPAN,
  NUMBER_START,
  NUMBER_ZOOM,
  RIM_FADE,
  SHEET_END,
  SHRINK,
  SHRINK_MAX,
  STRETCH,
  STRETCH_MAX,
  STRETCH_NARROW,
} from "./motion";
import {
  CAUSTIC_ALPHA,
  HAIRLINE_ALPHA,
  ITEM_DIM,
  ITEM_LIT,
  LENS_INK,
  LENS_INK_ALPHA,
  LENS_INK_GAIN,
  LENS_WARM,
  LINE_ALPHA,
  NUMBER_ALPHA,
  NUMBER_GAIN,
  RIM_ALPHA,
  RIM_COLD,
  RIM_WARM,
  RIM_WARM_ALPHA,
  SEPARATOR_ALPHA,
  type RGB,
} from "./palette";

// Runs the menu on the rendered stage: steps the simulation every animation frame and writes the frame to the DOM.
// Positions and sizes go out as unitless custom properties in design px (the CSS multiplies them by --u); opacity,
// colour and the lens's SVG geometry are written directly. Every write is skipped when the value hasn't changed, so
// the browser only repaints what moved. Returns a cleanup.

const REDUCED = "(prefers-reduced-motion: reduce)";

function part<T extends Element>(root: Element, name: string): T {
  const el = root.querySelector<T>(`[data-part="${name}"]`);
  if (!el) throw new Error(`glass-menu: missing [data-part="${name}"]`);
  return el;
}

function parts<T extends Element>(root: Element, name: string): T[] {
  return [...root.querySelectorAll<T>(`[data-part="${name}"]`)];
}

/** Rounds to two decimals, as the lens's SVG attributes are written. */
const r2 = (v: number) => String(Math.round(v * 100) / 100);

/** Channels between two colours, rounded. */
const mix = (a: RGB, b: RGB, u: number) =>
  `${Math.round(lerp(a[0], b[0], u))},${Math.round(lerp(a[1], b[1], u))},${Math.round(lerp(a[2], b[2], u))}`;

/** The lens's outline: an ellipse around (x, y), drawn as two arcs from its left end. */
function ellipse(x: number, y: number, rx: number, ry: number) {
  const f = (v: number) => v.toFixed(2);
  return `M${f(x - rx)} ${f(y)}a${f(rx)} ${f(ry)} 0 1 0 ${f(2 * rx)} 0a${f(rx)} ${f(ry)} 0 1 0 ${f(-2 * rx)} 0Z`;
}

export function mountGlassMenu(stage: HTMLElement): () => void {
  const halo = part<HTMLElement>(stage, "halo");
  const sheet = part<HTMLButtonElement>(stage, "sheet");
  const lines = parts<HTMLElement>(stage, "line");
  const content = part<HTMLElement>(stage, "content");
  const close = part<HTMLButtonElement>(stage, "close");
  const items = parts<HTMLButtonElement>(stage, "item");
  const numbers = parts<HTMLElement>(stage, "number");
  const filament = part<HTMLElement>(stage, "filament");
  const lens = part<SVGGElement>(stage, "lens");
  const outlines = [
    part<SVGPathElement>(stage, "lens-body"),
    part<SVGPathElement>(stage, "lens-clip"),
    part<SVGPathElement>(stage, "lens-edge"),
    part<SVGPathElement>(stage, "lens-rim"),
  ];
  const lensNumbers = parts<SVGTextElement>(stage, "lens-number");
  const lensHairlines = parts<SVGRectElement>(stage, "lens-hairline");
  const highlight = part<SVGEllipseElement>(stage, "highlight");
  const caustic = part<SVGEllipseElement>(stage, "caustic");
  const cross = parts<HTMLElement>(stage, "cross");

  const query = window.matchMedia(REDUCED);
  const m = createMenu();
  let frame = 0;
  let openShown = 0;
  let selShown = 0;

  const last = new WeakMap<Element, Map<string, string>>();
  const changed = (el: Element, key: string, value: string) => {
    let seen = last.get(el);
    if (!seen) last.set(el, (seen = new Map()));
    if (seen.get(key) === value) return false;
    seen.set(key, value);
    return true;
  };
  /** A style property or a custom property. */
  const css = (el: HTMLElement | SVGElement, prop: string, value: string | number) => {
    const v = String(value);
    if (changed(el, prop, v)) el.style.setProperty(prop, v);
  };
  const attr = (el: Element, name: string, value: string) => {
    if (changed(el, "@" + name, value)) el.setAttribute(name, value);
  };
  const flag = (el: Element, name: string, on: boolean) => {
    if (changed(el, "@" + name, on ? "1" : "")) el.toggleAttribute(name, on);
  };

  function draw() {
    const head = m.head.x;
    const shown = m.lens.x;
    const glow = m.glow;
    const gq = Math.round(glow * GLOW_STEPS) / GLOW_STEPS;
    const o = easeInOut(clamp(m.pp / SHEET_END));

    // 1. the sheet grows out of the button around the same centre; its corners relax as it opens
    const w = lerp(2 * BUTTON_R, SHEET_W, o);
    const h = lerp(2 * BUTTON_R, SHEET_H, o);
    const r = lerp(BUTTON_R, SHEET_R, o);
    css(sheet, "--x", CX - w / 2);
    css(sheet, "--y", CY - h / 2);
    css(sheet, "--w", w);
    css(sheet, "--h", h);
    css(sheet, "--r", r);
    css(sheet, "--rim", `rgba(${mix(RIM_COLD, RIM_WARM, gq)},${lerp(RIM_ALPHA, RIM_WARM_ALPHA, gq).toFixed(3)})`);

    // 2. the burger lines are the separators: pinned to the sheet, they spread and stretch with it
    const top = CY - h / 2;
    lines.forEach((el, i) => {
      const from = CY + (i - 1) * BURGER_GAP;
      const to = top + SEPARATORS[i] * (h / SHEET_H);
      const y = lerp(from, to, o);
      const lw = lerp(BURGER_W, w - SEPARATOR_INSET, o);
      css(el, "--x", CX - lw / 2);
      css(el, "--w", lw);
      css(el, "--y", y - LINE_LIFT);
      css(el, "--h", lerp(BURGER_H, SEPARATOR_H, o));
      css(el, "--a", lerp(LINE_ALPHA, SEPARATOR_ALPHA, o));
    });

    // the cross draws in once the sheet has settled
    const xu = easeInOut(clamp((m.pp - CROSS_START) / CROSS_SPAN));
    cross.forEach((el, i) => {
      const cw = CROSS_LEN * xu;
      css(el, "--w", cw);
      css(el, "--x", SHEET_X + SHEET_W - CROSS_INSET - cw / 2);
      css(el, "transform", `rotate(${(i ? -CROSS_TURN : CROSS_TURN) * xu}deg)`);
      css(el, "opacity", xu);
    });

    // 3. the items rise out of a blur one by one; the row under the lens brightens with the glow
    items.forEach((el, k) => {
      const u = easeInOut(clamp((m.pp - ITEM_START - k * ITEM_STAGGER) / ITEM_SPAN));
      const near = clamp(1 - Math.abs(head - (row(k) + ROW_MID)) / NEAR) * shown;
      css(el, "opacity", u);
      flag(el, "data-in", u >= ITEM_IN);
      if (u < ITEM_IN) {
        css(el, "--blur", ((1 - u) * ITEM_BLUR).toFixed(1));
        css(el, "--rise", ((1 - u) * ITEM_RISE).toFixed(1));
      }
      css(el, "color", `rgb(${mix(ITEM_DIM, ITEM_LIT, near * glow)})`);
    });
    numbers.forEach((el, k) => {
      const u = easeInOut(clamp((m.pp - NUMBER_START - k * ITEM_STAGGER) / NUMBER_SPAN));
      const near = clamp(1 - Math.abs(head - (row(k) + ROW_MID)) / NEAR) * shown;
      css(el, "opacity", u);
      css(el, "--a", NUMBER_ALPHA + NUMBER_GAIN * near);
    });

    // 4. the lens over the numbers: grows in on its spring, shrinks and stretches along its path with speed
    const a = easeOut(clamp(shown));
    const speed = Math.abs(m.head.v);
    const R = LENS_R * (1 - Math.min(SHRINK_MAX, speed * SHRINK)) * lerp(LENS_SEED, 1, a);
    const st = Math.min(STRETCH_MAX, Math.abs(m.head.v) * STRETCH);
    const ry = R * (1 + st);
    const rx = R * (1 - st * STRETCH_NARROW);
    const d = ellipse(LENS_X, head, rx, ry);
    for (const el of outlines) attr(el, "d", d);
    css(lens, "opacity", a > 0.01 ? 1 : 0);

    // what it shows: the numbers and separators under it, magnified around its centre
    const RR = Math.max(R, 1);
    lensNumbers.forEach((el, k) => {
      const u = (row(k) + ROW_MID - head) / RR;
      if (Math.abs(u) >= 1) {
        attr(el, "opacity", "0");
        return;
      }
      const y = head + RR * warp(u);
      const sc = Math.max(MIN_SQUEEZE, Math.min(LENS_POWER, stretch(u)));
      attr(el, "transform", `translate(${LENS_X} ${y}) scale(${LENS_POWER * NUMBER_ZOOM} ${sc * NUMBER_ZOOM})`);
      const near = 1 - Math.abs(u);
      attr(el, "fill", `rgba(${mix(LENS_INK, LENS_WARM, near * glow)},${LENS_INK_ALPHA + LENS_INK_GAIN * near})`);
      attr(el, "opacity", r2(Math.min(1, (1 - Math.abs(u)) / RIM_FADE)));
    });
    lensHairlines.forEach((el, k) => {
      const u = (SEPARATORS[k] - head) / RR;
      if (Math.abs(u) >= 1) {
        attr(el, "opacity", "0");
        return;
      }
      attr(el, "y", r2(head + RR * warp(u) - 0.5));
      attr(el, "opacity", r2(HAIRLINE_ALPHA * Math.min(1, (1 - Math.abs(u)) / RIM_FADE)));
    });
    const hx = LENS_X - R * HIGHLIGHT_X;
    const hy = head - R * HIGHLIGHT_Y;
    attr(highlight, "cx", r2(hx));
    attr(highlight, "cy", r2(hy));
    attr(highlight, "transform", `rotate(${HIGHLIGHT_TURN} ${hx} ${hy})`);
    attr(highlight, "rx", r2((HIGHLIGHT_RX * R) / LENS_R));
    attr(highlight, "ry", r2((HIGHLIGHT_RY * R) / LENS_R));
    attr(caustic, "cx", r2(LENS_X + R * CAUSTIC_X));
    attr(caustic, "cy", r2(head + R * CAUSTIC_Y));
    attr(caustic, "opacity", r2(CAUSTIC_ALPHA * glow * a));

    // the warm filament beside the active row, and the halo behind the sheet
    css(filament, "--y", head - FILAMENT_H / 2);
    css(filament, "opacity", glow * a);
    css(halo, "opacity", gq);
  }

  // Keeps the buttons in step with the menu: only the visible ones can be clicked or focused. Focus on a button that
  // goes away moves to the one that takes its place.
  function sync() {
    if (m.open !== openShown) {
      openShown = m.open;
      const active = document.activeElement;
      sheet.setAttribute("aria-expanded", m.open ? "true" : "false");
      if (m.open) {
        content.inert = false;
        if (active === sheet) items[m.sel].focus({ preventScroll: true });
        sheet.inert = true;
      } else {
        sheet.inert = false;
        if (active && content.contains(active)) sheet.focus({ preventScroll: true });
        content.inert = true;
      }
    }
    if (m.sel !== selShown) {
      items[selShown].removeAttribute("aria-current");
      selShown = m.sel;
      items[selShown].setAttribute("aria-current", "true");
    }
  }

  const loop = (now: number) => {
    step(m, now / 1000, query.matches);
    draw();
    sync();
    frame = requestAnimationFrame(loop);
  };

  const now = () => performance.now() / 1000;
  const onOpen = () => openMenu(m, now());
  const onClose = () => closeMenu(m, now());
  const onChoose = items.map((_, k) => () => choose(m, k, now()));
  const onKeyDown = (e: KeyboardEvent) => {
    hold(m, now());
    if (e.key === "Escape" && m.open) closeMenu(m, now());
  };

  sheet.addEventListener("click", onOpen);
  close.addEventListener("click", onClose);
  items.forEach((el, k) => el.addEventListener("click", onChoose[k]));
  window.addEventListener("keydown", onKeyDown);
  frame = requestAnimationFrame(loop);

  return () => {
    cancelAnimationFrame(frame);
    sheet.removeEventListener("click", onOpen);
    close.removeEventListener("click", onClose);
    items.forEach((el, k) => el.removeEventListener("click", onChoose[k]));
    window.removeEventListener("keydown", onKeyDown);
  };
}
```

### Reduced motion
Under `prefers-reduced-motion: reduce` (read every frame, so switching it live takes effect at once): no idle loop
(the menu stays closed until clicked), and the sheet, the items, the cross and the lens jump to open or closed, and
the lens jumps between rows, instead of moving (Contact and 04 still stop at 98.7% and 89%, as in the open menu).
The warm glow still fades in (0.95 s to 90%) and out.

## Build order
1. Set up the project, delete the leftovers, add `strict`, then `index.html`, `tokens.css` and `global.css`.
2. Add `geometry.ts` (the components render from it), then build the page, stage, halo, sheet, lines, content, lens
   and cross with their CSS, leaving the `useEffect` (and the `useEffect` / `mountGlassMenu` imports) out of
   `GlassMenu.tsx` for now (keep `useRef` and the stage's `ref`). With the CSS defaults the menu shows closed: the round glass button with its three burger
   lines in the middle of the stage, nothing else. Check it against "Done when".
3. Add `motion.ts`, `palette.ts`, `ease.ts`, `lens.ts`, `menu.ts`, `controller.ts` and the `useEffect` in
   `GlassMenu.tsx`; check the idle loop (opens at 0.9 s, the lens on Studio at 3.4 s, Journal at 5.0, Work at 6.6,
   closes at 8.0, every 10 s), then clicks on the button, the items and the cross, then the keyboard.
4. Check the other window sizes, touch and reduced motion.
5. Compare with this description section by section and fix the differences.
After each step: run the project and check it before going on.

## Done when
- [ ] At a 1080 × 1080 window (u = 1), at rest: a 152-px frosted glass circle centred in the window (464–616 on both
      axes) with a faint light top rim and three short light lines in its middle (42 wide, 13 apart); a near-black
      backdrop with a soft light just above the centre. Nothing else.
- [ ] 0.9 s after the first animation frame (just after load) the menu opens over 1.3 s with no bounce: by about
      1.85 s the sheet spans 280–800 × 250–830 with 48-px corners and the lines are the three separators (320–760,
      1 px tall, top edges at 479, 589 and 699); the cross draws in (centred on 744, 306); Work, Studio, Journal,
      Contact rise in one by one out of a blur, their numbers after them; at about 1.97 s the lens starts to grow in
      over "01", full size by about 2.3 s (centre 735, 425, radius 40, a white highlight top-left), showing "01"
      magnified and warm; Work turns warm white, a warm filament lights at x 310 beside it, a warm halo glows
      behind the sheet and the top rim warms.
- [ ] At 3.4 s the lens glides down to "02" (half-way in about 0.13 s, settled in about 0.5 s), slimmer and taller
      while it moves; Studio brightens as Work dims; the filament follows. Journal at 5.0 s, back up to Work at 6.6 s.
      At 8.0 s it closes in 1.05 s (lens first, then the items, the cross, and the sheet back into the button with the
      burger lines). It repeats every 10 s.
- [ ] Clicking the button opens it at once, also during a closing (it reverses); clicking an item moves the lens,
      also mid-glide; clicking the cross closes it; clicking the open sheet's empty glass does nothing. After 6 s with
      no click or key, the loop takes over at its current phase.
- [ ] A click on the closed button's left edge (where the invisible Studio row lies) opens the menu; hidden items and
      the hidden close button can't be clicked or focused.
- [ ] Keyboard: Tab focuses the button (white ring around it); Enter or Space opens the menu and moves focus to the
      chosen item (ring around its text); Tab / Shift+Tab move through the close button and the items; Enter / Space
      on an item moves the lens; Escape or the close button closes and focus returns to the button. A mouse click never
      shows a ring.
- [ ] On a wide window (1920 × 1080, 2560 × 1080) the stage is centred at full height and the backdrop continues past
      its sides; on a 390 × 844 phone the stage is 390 square in the middle; no visible edge where the stage ends.
- [ ] Nothing is ever cut off or scrolls at 1280 × 720, 1440 × 900, 1920 × 1080, 2560 × 1080, 768 × 1024, 375 × 667
      and 667 × 375.
- [ ] Reduced motion: no loop; a click opens the menu at once with the lens already in place; the glow still fades.
- [ ] One animation-frame loop (about 60 calls a second, also in development under StrictMode); no console errors.
- [ ] `npm run build` passes, and so does the scaffold's `npm run lint` (oxlint prints nothing when clean).

## Make it yours
- **Items:** `ITEMS` in `geometry.ts`. Four rows fill the sheet; for more or fewer, change `SHEET_H`, `ROW_*` and
  `SEPARATORS` (and the line count follows `SEPARATORS`). The items only move the lens: hook your navigation into the
  items' click handler in `controller.ts`.
- **Colours and glass:** `tokens.css` (backdrop, glass, filament, halo, lens body, focus ring); the colours that
  animate (rim, item text, numbers, the lens's view) are in `palette.ts`.
- **Timing and feel:** `motion.ts`: the loop (`LOOP`, `LOOP_OPEN`, `LOOP_CLOSE`, `LOOP_STEPS`), the hand-back
  (`HAND_BACK`), `OPEN_TIME` / `CLOSE_TIME`, when each part comes in, the lens's springs (`LENS_K/C`, `GLIDE_K/C`)
  and speed effects, the glow rates.
- **The lens:** `LENS_POWER` (1 is flat glass, higher magnifies more); the curve itself is in `lens.ts`; its size and
  position in `geometry.ts`.
- **Size:** the stage is 1080 × 1080 design px and fills the window's shorter side (`--u` in `tokens.css`).
- **Labels:** the button's `aria-label` ("Menu") in `Sheet.tsx`; the close button's ("Close menu") and the
  navigation's ("Main") in `Items.tsx`.
