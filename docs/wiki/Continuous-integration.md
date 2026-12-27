A plugin made from the template is public and runs its checks in GitHub Actions, from `.github/workflows/ci.yml`. It runs on every pull request, on every push to `main`, and by hand. A private repository runs the jobs only while the organization variable `RUN_REMOTE_CI` is `true`; [Making a plugin private](Making-a-plugin-private.md) covers that case.


## The jobs

| Job | What it runs | Notes |
| --- | --- | --- |
| `checks` | The shared chain in `UAMS-Web/uams-ci-workflows`, pinned to a release tag in `.github/workflows/ci.yml` | The unit suite on Linux, Windows and macOS and the other jobs on Linux, as the chain classifies them (`linux-only: false`); mutation testing is off with `mutate: false` until the repository's coverage is full; plus the plugin jobs: floor lint on PHP 8.2, the download-archive check and phpcs. The unit suite runs as `composer test:unit`. Its checks report as `checks / <job name> (<operating system>)`. |
| `integration` | `composer test:integration` in three legs: single site, multisite, and the floor | A plain job beside the call, because its MySQL service and WordPress download are not in the chain. The first two legs run WordPress 7.0.8, the version most sites run, on PHP 8.4. The floor leg runs WordPress 6.8 on PHP 8.2, the oldest versions the plugin's header declares, and installs only the integration setup. |
| `spell` | `npm ci`, then `npm run spell` | cspell over the repository with `cspell.json` and `project-words.txt`, as the shared `spell-check` skill sets it up. It refuses a run that checked fewer than 30 files. A flagged word is reworded first; a dictionary entry needs a stated reason. |
| `CI` | Reads the results of `checks`, `integration` and `spell` | The one check a ruleset requires from this workflow. It runs `if: always()` and fails unless every needed job reports `success`; a `skipped` or `cancelled` job fails it. In a private repository with `RUN_REMOTE_CI` off, the other jobs are skipped and `CI` succeeds after printing that no chain ran. |

The setup action (`.github/actions/setup/action.yml`) installs the integration suite's Composer dependencies by default, because the chain's PHPStan job needs them.

## Adding a job, or moving the pin

- **A job added beside the call carries the same `if:` as the others**, so that a private repository with the switch off starts no runner for it.
- **A job added beside the call goes in the `needs:` list of `CI`.** The chain's `aggregate-needs` job fails the pull request when one is missing. Do not rename `CI`, and do not rename `checks` without changing that list.
- **To take a newer chain, move the pin** in the `checks` call to the next tag.

## Required checks

A ruleset on `main` requires three contexts: `CI`, and the two pull-request body checks, `Attribution footer` and `Closing keywords`. A private repository with `RUN_REMOTE_CI` off does not require `CI`; see [Making a plugin private](Making-a-plugin-private.md). Because only `CI` names this workflow, adding or renaming a job needs no ruleset edit.

## Background

The [decision log](https://github.com/UAMS-Web/uamswp-admin-columns/blob/main/docs/DECISIONS.md) records why the chain is shared, why `integration` stays beside it, and why one aggregate check is required instead of each job.
