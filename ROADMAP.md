# Roadmap

**Now: v0.1, then v0.2.**

**v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**v0.2** (the F9 to F11 features of SPEC §8, marked **v0.2**; no new table, no migration). v0.2 issues do not wait for a release (Mike, 2026-12-25). **Build order for v0.2, after the v0.1 milestones:** 1. `Warranty\Terms` with its tests (the date logic first). 2. `Admin\TermsForm`, then the expiry cell in the list and detail, then the two CSV columns. 3. `Admin\Certificate`. 4. `Status\Insights` last. Each with the tests listed under "v0.2 tests" in SPEC §12.

**Next:** feedback from the first users, then the rest of the **later** rows of the parity table (v0.2 covers expiry, certificate and insights), then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
