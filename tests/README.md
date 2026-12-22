# Tests

`bash tests/run.sh` checks PHP syntax, builds a throw-away database, starts the site on port 8099 and runs the browser tests in `tests/e2e` (partner signup, ranks and benefits, Fellowship tracking, the applicant journey, student rules, the announcement banner).
It never touches `data/` content you care about on a live server: run it only on a developer machine or in CI (it deletes `data/*.sqlite*`).
GitHub runs it automatically on every pull request (`.github/workflows/ci.yml`).
