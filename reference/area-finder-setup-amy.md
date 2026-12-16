# Setting up the Area Finder (postcode lookup) — step-by-step

**What it does:** a visitor types their postcode on the **Areas** page and is sent
straight to their regional page (their local area / rep) — just like the Stannah
"find your branch" tool. It also adds breadcrumbs (Home › Areas › …) to those pages.

You only need to do two things: **(1)** make sure each regional page sits *under* the
Areas page, and **(2)** drop the finder onto the Areas page. The postcode map is
already built in — you don't need to enter any postcodes.

Everything below is done in the normal WordPress admin (**Pages**). Nothing technical.

---

## Part 1 — Check the regional pages sit under "Areas"

The finder sends people to the regional pages that live **underneath** the Areas page
(their web addresses look like `/areas/commercial-lighting-north-west/`).

1. Go to **Pages** in the left-hand menu.
2. You should see the **Areas** page, and the nine regional pages. They should appear
   **indented underneath Areas**, like this:
   - Areas
     - — Commercial Lighting North West
     - — Commercial Lighting North East
     - — Commercial Lighting Midlands
     - — Commercial Lighting London
     - — Commercial Lighting South
     - — Commercial Lighting Wales
     - — Commercial Lighting Scotland
     - — Commercial Lighting Northern Ireland
     - — Commercial Lighting Channel Islands

3. **If a regional page is NOT indented under Areas** (it's sitting at the top level
   on its own), connect it:
   - Hover over the page name and click **Quick Edit**.
   - Find the **Parent** dropdown and choose **Areas**.
   - Make sure **Status** is **Published**.
   - Click **Update**.
   - Repeat for any other regional page that isn't under Areas.

> That's all Part 1 needs. The finder automatically finds every published page under
> Areas — you never have to link them by hand.

---

## Part 2 — Add the postcode finder to the Areas page

1. Go to **Pages → Areas** and click **Edit** (this opens the block editor).
2. Click where you'd like the finder to appear (usually just under the intro text).
3. Click the black **＋** (top-left, or the one that appears in the page).
4. Click the **Patterns** tab.
5. In the category dropdown choose **Ricoman — Page**.
6. Find and click **"Areas · Postcode finder"** — it drops straight in.
7. Click **Update** (top-right) to save.

---

## Part 3 — Test it

1. Open the live **Areas** page (click **View Page**).
2. Type a postcode and click **Find my area**. For example:
   - `WA4` → should go to **North West**
   - `CH5` → should go to **Wales**
   - `LL57` → should go to **Wales**
3. Try a made-up one like `ZZ1` — it should say it couldn't match and show an
   **"Or choose your area"** list instead, so nobody hits a dead end.

If a postcode goes somewhere you didn't expect, just note the postcode and where it
landed and send it over — it's a one-line fix.

---

## Good to know

- **You don't need to enter any postcodes.** The full UK map is already built in.
- If you ever *do* want to change where a postcode goes, it's all editable under
  **Ricoman → Area Finder** in the admin (there's a simple list of
  `postcode = region`, plus a "Reset to default" button).
- **Breadcrumbs** (Home › Areas › …) appear automatically on the Areas page and all
  the regional pages — nothing to switch on.
- The breadcrumb and page heading follow each page's **title**, so renaming a page
  updates them automatically.
