# For reviewers

## Reading the tool itself, in order

1. [src/Cli/Commands/Port.php](src/Cli/Commands/Port.php) and [src/Cli/Commands/Verify.php](src/Cli/Commands/Verify.php). Each method `run()` names the stages, top to bottom.
2. The stages in [src/Stages/](src/Stages): `Port/Check`, `Convert`, `Port/Apply`, `Port/Report`, then `Verify/Read`, `Verify/Compare`, `Verify/Report`. Spend the most time on two: `Port/Apply` changes your checkout, with one `git cherry-pick`, and `Verify/Compare` decides what a reviewer does not have to read.
3. [src/Git/](src/Git): `Git` runs git, `Core` and `Extension` say which commands may run where, and `Objects` writes files, trees and commits.
4. [tests/EndToEnd/](tests/EndToEnd): `VerifyTest` has the ways in which a commit can be something else than it says. `SafetyTest` has what the tool never does.
5. [docs/RULES.md](docs/RULES.md) for the conversion, and then `src/Rewrite/` with [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) beside it.
6. [src/Import/](src/Import) last. It runs once and is then deleted.

The rest of this page has three lists, one for each kind of pull request that comes from this folder. Copy the one that fits into your review. Before you run `verify`, stay on trunk, so that trunk's version of this folder does the checking. Get the pull request's commits with `git fetch origin pull/<number>/head`; `git log FETCH_HEAD` shows their ids.

## A change to the tool

- [ ] `composer check` passes, and I read the changed examples in `tests/fixtures/`.
- [ ] Each changed name was not in a release yet. Each name set by hand has a reason that I accept.
- [ ] `composer check` was run with `WOOPAYMENTS_PORT_EXTENSION` set, so that no test was skipped.
- [ ] Each new line in `config/exceptions.json` has a reason that is true. I looked at the code it names.
- [ ] Each new path in `removed_from_core` has a reason. None is about subscriptions, because core deletes no such code.
- [ ] A new rule is needed because real code needs it. Stopping would not do.
- [ ] If the output changes, the pull request says how, with a comparison on the real extension, and `doctor` agrees with the new known result.

## The import

- [ ] `doctor` says "ok" on every line and lists nothing that stops the import, after a `git fetch origin` in the clone of the extension. So the extension has the changes in `prerequisites/`, someone approved each name, and every place in core is settled.
- [ ] The import tip in `config/extension.json` is the commit we want. It has the whole removal of the bundled subscriptions engine, not only of the traces under `must_be_gone`, and that list was not made shorter to let the import run.
- [ ] The changes in `prerequisites/` were reviewed and tested in the extension.
- [ ] I reviewed the names, in the order that the README gives.
- [ ] I read [docs/RULES.md](docs/RULES.md), its list of what the rules do not see, and `config/exceptions.json`, and I know who repairs the lines marked `"in_core": "repair"`.
- [ ] I checked out the commit that merges the import, on the pull request's branch and not the one that GitHub makes later, and `verify HEAD` says "Identical to the tool's output". It makes the whole import again and checks the merge too. The merge's first parent is core before the import, the second is the last commit of the import.
- [ ] The branch has no commit before that merge that trunk does not have. `git log --first-parent trunk..<that merge>` shows only the merge.
- [ ] `.git-blame-ignore-revs` names the commit "rules" of the import, and `AGENTS.md` has the notes. `import` printed both.
- [ ] Commits after that merge are only merges of trunk, what the README lists under "What the import pull request needs besides the tool's output", and repairs by people. I read them as normal code, and the paths outside PHP that the description lists are among them. So are the two patches in `docs/` whose names start with `after-the-import`.
- [ ] **Core's own PHPUnit jobs pass on this branch and run as many tests as on trunk.** The carried tests are out of core's suites, or their own start-up is here too. How PHPStan, PHPCS and ESLint treat the carried folders is decided, and `.gitignore` has the exception for `Vendor/`.
- [ ] It will be merged as [docs/MERGING.md](docs/MERGING.md) says, and an administrator has allowed that for this one pull request.
- [ ] What the README lists under "What the generated files expect from core" is in place.
- [ ] The result was run in a store, and its tests passed there. **This tool does not show that.**

## A port

- [ ] `verify <commit>` lists no file to read, or I read each one that it lists, and the description says what was decided there.
- [ ] I read each line that starts with "For a person".
- [ ] The extension change that `verify` names is the one that this pull request is about.
- [ ] New names, if any, are good names. They cannot change after a release, and nothing else asks for an approval.
- [ ] Any other change to the tool's tables and settings that `verify` lists has a reason.
- [ ] I read the other commits of the pull request like any other change. `verify` says nothing about them.
- [ ] The squashed message will keep the `WooPayments-...` lines.
- [ ] I read what the description lists under "What a person did or must check" and as not ported. The changelog entry suits merchants, or is not for them.
- [ ] Nothing in the change is on the list of what the rules do not see, in [docs/RULES.md](docs/RULES.md).
- [ ] Core did not change something elsewhere that this change relies on. Git finds only changes to the same lines.
- [ ] The change works in core. **This tool does not show that.**
