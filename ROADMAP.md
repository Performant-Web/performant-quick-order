# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lines\Parser`, `Lines\Resolver`, `Cart\Adder` with PHPUnit (F2, F4, F5). Milestone 2: `Form\Renderer`, `Form\Handler`, `Form\Cacheless` (F1, F6, F9). Milestone 3: `Rest\SkuSearch` (F3), `Blocks\Register`. Milestone 4: `Settings`, `Diagnostics`, `Lifecycle` (F10, §14).

**Then: v0.2** (the **v0.2** lines in SPEC §4 and §7: F11 CSV upload, F12 Order again, F13 Variation list). v0.2 issues do not wait for a v0.1 release; they wait only for the component they build on.

**v0.2 build order:**
1. `Lines\CsvReader` with PHPUnit, then the file field in `Form\Renderer` and `Form\Handler` (F11). Builds on Milestones 1 and 2.
2. `Orders\Reorder` with PHPUnit, then `Orders\Button` (F12). Builds on `Cart\Adder` and `Lines\Resolver`; first confirm SPEC §15 questions 5 and 6.
3. `Rest\Variations`, then `Form\VariationPicker` and the `variation_hint` message (F13). Builds on `Rest\SkuSearch` (Milestone 3); first confirm §15 question 8.

**Then: v0.3** (banked, `priority:3`): the free-build features that SPEC §4 marks **later**: search by product ID and Global Unique ID, product images in results, the four extra label formats, an add row button, and excluding out-of-stock products. The planner files these issues after the SPEC PR merges.

**Next:** feedback from the first users. Title search is not planned for the free plugin (SPEC §7, decided #99). Saved lists come after that feedback, if users ask, with the stored data SPEC §7 sets out. Then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
