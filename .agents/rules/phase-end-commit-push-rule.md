# Phase-End Commit & Push Rule (Binding — PLAN.md Rule R9)

Whenever a phase is completed and `.\agent\general-check.ps1` (Rule R8) passes:

1. **Commit task-wise** using the Rule R7 dotted phase scope (`<type>(phase-<N>.<point>): <summary>`).
2. **Push to `origin/main`** immediately (`git -c http.sslBackend=openssl push`) so the remote repository stays synchronized at the end of every phase.
3. Any non-phase rules or project-setup changes added at the same time must be committed separately under `(project-setup)` or `(extra-work)`.
