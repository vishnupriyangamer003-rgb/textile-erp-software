# Git Commit Naming Rule (Binding — PLAN.md Rule R7)

Every `git commit` in this repository **must** use a phase-wise dotted scope in its subject line:

```text
<type>(phase-<N>.<point>): <summary>
```

- **Allowed `<type>` values**: `feat`, `fix`, `docs`, `test`, `refactor`, `chore`, `style`, `perf`, `build`, `ci`.
- **Required scope**: `phase-<N>.<point>` (or `phase-<N>.<point>.<subpoint>`), matching the phase and task ID in `agent/STATUS.md` (e.g., `phase-9.2`, `phase-10.1`, `phase-0.1`), **OR** `project-setup` / `extra-work` for non-phase side work (rules, project setup, general tooling/checks).
- **Examples**:
  - `feat(phase-9.2): add manufacturing order UI and stages screens`
  - `test(phase-9.2): add ProductionUiTest and authz matrix pin`
  - `docs(phase-9.2): update PLAN, STATUS, and TESTPLAN for Phase 9 close`
  - `chore(phase-0.1): enforce phase-wise commit-msg hook`
- **Enforcement**: `.githooks/commit-msg` rejects any commit message that does not match this pattern (except `Merge ` and `Revert ` commits). Never bypass it with `--no-verify`.
