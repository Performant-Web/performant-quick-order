# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lines\Parser`, `Lines\Resolver`, `Cart\Adder` with PHPUnit (F2, F4, F5). Milestone 2: `Form\Renderer`, `Form\Handler`, `Form\Cacheless` (F1, F6, F9). Milestone 3: `Rest\SkuSearch` (F3), `Blocks\Register`. Milestone 4: `Settings`, `Diagnostics`, `Lifecycle` (F10, §14).

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
