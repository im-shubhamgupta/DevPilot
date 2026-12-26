# Git Review module — docs

Git Review compares branches by date and shows the code written for a feature, for code review (decision D-017: a separate module inside DevPilot).

| Document | What it answers | Read it when |
|---|---|---|
| [plan.md](plan.md) | How the module works: design, API, phases (G1–G6), status, tests, safety | You build or change Git Review |
| [guide-hi.md](guide-hi.md) | (हिंदी) कौन-से commits दिखते हैं, `--first-parent` क्या है, Tracking tab कैसे चलाएँ, Git कहाँ चलता है, रोक कहाँ लगाएँ | आप tool इस्तेमाल या review करते हैं |
| [meld-script.md](meld-script.md) | The older quick script: compare two branches by date in Meld | You want a quick compare without the app |

**Code:** backend `backend/modules/GitReview/`, frontend `frontend/src/modules/git-review/`.
**Rules:** the "Modules" sections of [../../rules/backend.md](../../rules/backend.md) and [../../rules/frontend.md](../../rules/frontend.md).
**Going live:** the Git Review items in [../../11-production-checklist.md](../../11-production-checklist.md).
