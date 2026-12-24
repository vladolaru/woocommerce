# Checklist for approvers

Three kinds of pull request come from this folder. Copy the list that fits into your review. Before you run `verify`: check out trunk's version of this folder, run `composer install` in it yourself, and see that "Read from" in the output names the extension's real repository. The README says [what each "yes" proves](README.md#what-each-yes-proves).

## A change to the tool

- [ ] `composer check` passes, and I read the changed examples in `tests/fixtures/`.
- [ ] Each changed name was not in a release yet. Each name set by hand has a reason that I accept.
- [ ] Each new line in `config/exceptions.json` has a reason that is true. I looked at the code it names. For a line in `removed_code`, I know what happens when it runs.
- [ ] Each new path in `removed_from_core` has a reason, and someone decided it. None is about subscriptions, because core deletes no such code.
- [ ] A new rule is needed because real code needs it. Stopping would not do.
- [ ] If the output changes, the pull request says how, with a comparison on the real extension, and `doctor` agrees with the new known result.

## The import

- [ ] `doctor` says "ok" on every line, after a `list` that fetched the extension. So the extension has the changes in `prerequisites/`, nobody left a question open, and every place in core is settled.
- [ ] The import tip in `config/extension.json` is the commit we want. It has the whole removal of the bundled subscriptions engine, not only of the traces under `must_be_gone`, and that list was not made shorter to let the import run.
- [ ] The changes in `prerequisites/` were reviewed and tested in the extension.
- [ ] I reviewed the names, in the order that the README gives.
- [ ] I read [docs/RULES.md](docs/RULES.md), its list of what the rules do not see, and `config/exceptions.json`, and I know who repairs the lines marked "NOT RIGHT IN CORE".
- [ ] I checked out the merge commit of the import, and `verify HEAD` says "Identical to the tool's output". It makes the whole import again and checks the merge too.
- [ ] Commits after that merge are only merges of trunk and repairs by people. I read the repairs as normal code, and the paths outside PHP that the description lists are among them. So are the two patches in `docs/` whose names start with `after-the-import`.
- [ ] It will be merged as [docs/MERGING.md](docs/MERGING.md) says.
- [ ] What the README lists under "What the generated files expect from core" is decided and in place.
- [ ] The result was run in a store, and its tests passed there. **This tool does not show that.**

## A port

- [ ] `verify <commit>` says "Identical to the tool's output", or it shows only the lines that the description says a person changed. I read those lines.
- [ ] The extension's title that `verify` prints is the change that this pull request names, and the author is the extension's author.
- [ ] No other commit of this pull request touches the tool's folder.
- [ ] The squashed message will keep the `WooPayments-...` lines.
- [ ] New names, if any, are good names. They cannot change after a release.
- [ ] I read what the description lists under "What a person did or must check" and as not ported. The changelog entry suits merchants, or is not for them.
- [ ] Nothing in the change is on the list of what the rules do not see, in [docs/RULES.md](docs/RULES.md).
- [ ] Core did not change something elsewhere that this change relies on. Git finds only changes to the same lines.
- [ ] The change works in core. **This tool does not show that either.**
