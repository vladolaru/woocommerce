# WooPayments port tool

WooPayments is moving from its own repository into WooCommerce core. This tool does the mechanical part: it takes the extension's code and history and writes them the way core needs them, with core's folders, namespaces and class names. After the first import it does the same for one extension pull request at a time.

You are probably here because a pull request was made with it. **Review this folder instead of the thousands of files it writes.** The conversion always gives the same output for the same input, git applies it to core, and one command tells a reviewer which files of a port need reading. [REVIEW.md](REVIEW.md) is a checklist for whoever approves.

> **`import` stops until everything it needs is true,** and `doctor` lists what is missing. `import --practice` goes on and shows how the tool works.
>
> - **The import tip must have four changes of the extension.** Its container finds classes under their new names ([prerequisites/](prerequisites) has that change, only to check for it). One class knows where scripts, styles and images are. The code compares its own version, not the one that it reports. The bundled subscriptions engine is gone. For the last three, `config/extension.json` names a text or file that must be there or gone.
> - **Every place in core must be settled.** The history carries each file at its final path, and later ports look for it there. `open` in `config/layout.json` has what is not. It is empty now.
> - **Every name must be approved.** A row of the name table without `"approved": true` waits. Most rows wait: the rules gave those names, and nobody has read them yet.
> - **No line of product code may be wrong in core.** `config/exceptions.json` marks such lines with `"in_core": "wrong"`.
>
> **The pull request of the import needs more than the tool's output.** Without that, most of core's own tests stop running on trunk. [The list](#what-the-import-pull-request-needs-besides-the-tools-output) is short.

## What it does

An extension change becomes a core commit in four stages. `verify` tells a reviewer about the result, in four stages too. Each stage is one class in [src/Stages/](src/Stages), and prints one line.

| `port` | `verify` |
| --- | --- |
| **1 Check.** Everything the tool needs is here, the extension's change is found, and core is ready for a cherry-pick. | **1 Read.** One core commit, and the extension commit that it names. |
| **2 Convert.** The whole extension before the change, and after it, in core's shape. | **2 Convert.** The same. |
| **3 Apply.** `git cherry-pick` puts the difference on your branch. | **3 Compare.** Each file: the extension's, merged by git, or to be read. |
| **4 Report.** What a person must do, and the text for the pull request. | **4 Report.** What to read, the names, and what was not checked. |

This is a port that git could not finish alone:

```text
port #7  Use a third country
1 Check    ok    extension 306528fe0217 (origin/develop of ../woocommerce-payments), onto core 5d0f4a7be21c on branch woopayments-port/7
2 Convert  ok    2 files
3 Apply    stop  1 of 2 files collide with core's own changes
4 Report
   Collided: plugins/woocommerce/src/Internal/WooPayments/Account.php
   The extension's change, converted: git show 9b1c22f0a6de
   Text for the pull request: /path/to/core/.git/woopayments-port-7.md
   Next: fix the files that collided, git add them, then: git cherry-pick --continue, then: tools/woopayments-port/bin/woopayments-port verify HEAD      To give up: git cherry-pick --abort
```

What the conversion does:

- It **moves** files, **renames** classes and namespaces, and corrects what refers to them. Old class names can keep working. [docs/RULES.md](docs/RULES.md) has every rule with an example.
- It **writes core's text domain,** `woocommerce`, in every translation call, in PHP and in scripts. The same text is also the extension's slug; there it stays, and the report names each line that a port adds with it. A call that the rule does not know would show there too.
- It **puts the PHP tests into core's own layout,** named after the class they test.
- It **sets `@version`** in a template that a port adds or changes to WooCommerce's version, because core asks for that. The import leaves these lines as they are.
- It **keeps** the original author, date and message. References in messages change, because GitHub would close core's own issue 123 for a `Fixes #123` and leave a mark on the extension's issues at every push. Links to `redirect.github.com` do neither.
- It **writes the changelog entry.** Until a release has the built-in, that entry is only a comment.
- It **stops** at code it has no rule for, and at code that uses something of the extension that core does not carry. It never guesses.
- It **corrects only PHP** otherwise. It lists the paths in scripts and stylesheets that no longer lead to the same file, the heredocs and unknown doc tags in PHP that hold an old class name, and the addresses in PHP tests that no rule converts. People repair those in core.
- It **does not** judge, reformat or improve code. It does not know what a change means.

**This tool converts text. It cannot show that the result works.** Loading the code in a store and passing its tests there is a separate step, before the code gets into trunk.

## What it never does

- It never pushes.
- It never opens a pull request.
- It never makes a branch or switches to one.
- It never rewrites history: a port is one new commit on your current branch.
- It never changes content, branches, settings or working files in your clone of the extension, and never fetches there.
- It never contacts GitHub or any other server.

Each line has a test in [tests/EndToEnd/SafetyTest.php](tests/EndToEnd/SafetyTest.php). `import` is the one exception to the third line: it makes the branch of the import.

`port`, `verify`, `list` and `doctor` only read your clone of the extension. `import` borrows the clone's objects, and so does `verify` on a commit of the import. Git itself may then give some object files there a new modification time. Their content stays the same, and at most git keeps unused objects there for longer. [tests/EndToEnd/ImportTest.php](tests/EndToEnd/ImportTest.php) has the test for these two.

In core, the converted files are written as git objects, also in a dry run and by `verify`. Nobody sees them until a commit uses them, and git deletes the unused ones after some weeks. The text for a pull request goes into core's `.git` folder. Your own git settings and hooks count for the cherry-pick, as for any other. One command writes other files: `rewrite --export` fills a new folder that you name. `doctor` leaves nothing behind.

## Links in old messages

**Every `#N` in an old message becomes a link with `/issues/N`, also when N is a pull request.** `Fix the button (#10)` becomes `Fix the button (https://redirect.github.com/Automattic/woocommerce-payments/issues/10)`.

- **Why that is right:** GitHub leads `/issues/N` to the pull request when N is one. Tried on 2026-12-27 with 14 numbers, 7 pull requests and 7 issues: each link opened the right page. A link to `redirect.github.com` closes nothing and leaves no entry on the other side. That is from a trial of 2026-12-12 in two test repositories; its report, `spike-github-reference-behaviour.md`, is with the WooPayments team and not in this repository.
- **What it costs:** the address of a link to a pull request says "issues".
- **What it spares:** a list of all pull request numbers that someone must keep up to date, and any contact with GitHub. The output is the same on every machine and on every day.

An address that a message writes out in full keeps its kind. The tool's own line `WooPayments-PR` says `/pull/N`, because there the tool knows it.

## Set up

You need PHP 8.1 or newer, Composer, git 2.45 or newer, about 2 GB of free memory, and core's own workspace: after `pnpm install` in core's top folder, Node and TypeScript are there, and the tool reads scripts with them. You also need a clone of both repositories, with their whole history.

The tool works on the core checkout it sits in. It reads the extension from `../woocommerce-payments`, beside core. When yours is elsewhere, say so with `--extension=<folder>` or `WOOPAYMENTS_PORT_EXTENSION`. It reads the branch `origin/develop` as you last fetched it, so what is checked out there does not matter.

```sh
composer install --working-dir=tools/woopayments-port
git -C ../woocommerce-payments fetch origin
tools/woopayments-port/bin/woopayments-port doctor   # says "ok" or what to do, line by line
```

## Commands

Every command has `--help` and `--json`. `--json` gives the same as the text, and all of a list that the text cuts.

| Command | What it is for |
| --- | --- |
| `doctor` | Can the tool run here? It says what to do about each problem. Until the import is in core, it also lists what stops it; that is no problem of your setup. |
| `port <pull request, commit or branch>` | Ports one extension pull request as one commit on the current branch: a merged one by its number or commit, one that is not merged by its branch. `--dry-run` converts it and asks git whether it would apply. `--force` ports a change again. |
| `list` | Which extension changes has nobody ported yet into what is checked out here, is any there twice, and which ports are of a branch that is not on the extension's main line? It says how new your clone of the extension is. The `WooPayments-Commit` lines in the messages of core's history are all that it reads. The text of a port's pull request carries a copy of them for people, and no command reads that copy. |
| `verify <core commit>` | Which files of this port must a person read? See [What `verify` says](#what-verify-says). It also checks the commits of the import and the merge that brings them in. |
| `explain <file>` | Why did this line change? Every change in one file, with the rule, before and after. |
| `rewrite <extension commit>` | Converts the whole extension, prints the git tree, and lists what a person must repair. `--export <folder>` writes the files so you can look at them. |
| `import` | The first import: history, rules, later commits and removals, on a new branch. `--dry-run` also lists what stops the real one. `--practice` makes the branch anyway; its last commit says so, and `verify` refuses it. |

| Exit code | Meaning |
| ---: | --- |
| 0 | Done, or nothing wrong. |
| 1 | A check found something, and lists it (`verify`, `list`, `doctor`, `import --dry-run`). |
| 2 | The command line was wrong. |
| 3 | The tool stopped because it could not go on. The message says why and what to do. |
| 4 | A port needs a person: files collided, or git could not make the commit. |

## Port a pull request

1. Fetch both repositories. `list` shows what is not ported. Port in its order when you can.
2. Check out trunk, up to date, and make a branch from it: `git switch -c woopayments-port/<number>`.
3. Run `port <number>`. Read what stands under "Report", above all the lines that start with "For a person".
4. Run `verify HEAD`, push the branch and open the pull request yourself, into trunk. The printed file has the text for it, in the sections of core's template. Fill in the testing steps: the tool does not know them.

**An open pull request** is ported by its branch: `port origin/<branch>`, or `port <commit>`. For a branch in a fork, first run `git fetch origin pull/<number>/head` in your clone of the extension, and give the commit that `git rev-parse FETCH_HEAD` prints there. The port is one commit with everything since the branch left the extension's main line. It has the message and the author of the branch's last commit, and a line `WooPayments-Since` says where the branch started.

**Until that branch is merged,** `list` names its port under "Ports of branches", with the branch's last commit and the core commit. **When its pull request is merged later,** `list` counts it as ported only if it was merged with a merge commit; a squashed one is a new commit, and `list` shows it as not ported and goes on naming the branch. Port it by its number then: git finds the lines that core has already, so the new commit holds only what changed since your port, and its changelog entry.

**Later changes to the same code** go into commits of their own on that branch. The port then stays a commit that `verify` can check.

**A port can be empty,** because core has the change already or a person kept everything that core has. The commit then changes no file and only records that the pull request is dealt with. Merge its pull request like any other, or `list` shows the change as not ported for good. Nobody has seen GitHub squash a pull request that lists no file at all. Try that on a fork before the first real one.

**Two ports made side by side** can be merged in any order, because each names only the classes that its own change adds, in a file of its own. When each adds a class, git can report a conflict in `Legacy/OldNames.php`, because their new lines are neighbors. Keep both lines.

**Core's copy of the client is not reformatted after the import,** because that makes later ports collide. Whether and when core's Prettier and ESLint cover the carried client is a separate decision for core. When it is taken, the extension has to be formatted the same way, or ports end.

[docs/MERGING.md](docs/MERGING.md) has the whole route: how the import and the ports get into trunk, and what breaks otherwise.

## When a port stops

This part is for engineers and their agents. The line that says `stop` names the stage. **When Check or Convert stops, nothing has changed.** Correct what it says and run the same command again.

### Check stops

| It says | What to do |
| --- | --- |
| There is no clone of the extension, or it does not have a commit or a pull request | Clone it, fetch there, or name the right folder. A pull request is found by the `(#123)` at the end of a commit's subject on `origin/develop`; when it has none, give the commit instead of the number. One that is not merged has no number there: give its branch, as `origin/<branch>`. The commit of a deleted branch needs `git fetch origin <its full id>`. |
| The commit shares no history with the extension's main branch | It is not a branch of the extension. Give another one. |
| This checkout is on trunk, or no branch is checked out | Run the printed `git switch -c`. Trunk takes pull requests only. Any other branch is yours, so `port` commits to it without asking. |
| Uncommitted changes, or a merge, rebase, revert or cherry-pick is under way | Commit, stash, finish or abort it with git. The tool must not mix a port with your work. |
| The change is already in this core history | Usually there is nothing to do. `--force` ports it again, for example after a revert. |
| This checkout has only the newest part of core's history | Run `git fetch --unshallow`. |
| The commit message has a line that only this tool may write, or would still leave a mark on GitHub | Add a row for that commit to `data/reference-exceptions.json`, and commit it. |
| Something the tool needs is missing | `doctor` shows all of it at once. |

### Convert stops

The message lists every place at once, with the file, the line, the code and what to do.

- **"The tool has no rule for the code", or the code "uses" something that no file in core declares.** The better way is to write the code another way in the extension: it keeps working there, and the next person has no exception to read. The other way is to add the line to the list in `config/exceptions.json` that the message names, with a reason, in a pull request of its own that is merged first. An exception holds for one line of one file. When that line changes, the tool stops again.
- **The code uses a class that core leaves out on purpose.** The message says so. Decide what core has instead, which can be nothing, and add the lines and that to `left_out_classes` in `config/exceptions.json`, also in a pull request of its own. A public method stays, because other code may call it: it can do nothing, or give back what it got. Later ports keep doing the same until one of these lines changes, and then the tool stops again. A name that only stands in a comment does not stop it. The port lists that line for you.
- **A class gets no name, or a name that is taken.** Choose one and add a row to `data/name-table.json`, or for a test to `data/name-table-tests.json`, with `"how": "by hand"` and `why`. Merge that first, in a pull request of its own.
- **Anything else** names a file that is written in an unusual way, or a setting that is wrong. The message says what to correct.

If none of this helps, port the change by hand. Read the extension's change, make the same one in core, and put a line `WooPayments-Commit: <the extension commit in full>` at the end of the message, so that `list` knows about it. `verify` stops at the same place as `port`, so the reviewer reads all of that commit.

### Files collide

Core and the extension changed the same place. This is normal. A `git cherry-pick` is now under way, and everything from here is plain git; the tool plays no part in it.

1. `git status` shows the files. The files that did not collide are staged already.
2. `git show <commit>`, with the commit that the report prints, shows the extension's change in core's shape. `git log -p HEAD -- <file>` shows what core did to the file.
3. Edit each file so that it does what both sides want, and `git add` it. When one side deleted or moved a file, there are no marks in it: decide where the change belongs and make it there. The marks can hold lines of an earlier extension change that is not ported yet. Leave those out.
4. `git cherry-pick --continue`. Or `git cherry-pick --abort`, and everything is as it was.
5. `verify HEAD` lists each file that you resolved as one to read. **That is the right answer, not a mistake to correct.** Say in the pull request what you decided for each.

Leave the `WooPayments-...` lines in the message. With its usual settings, git drops lines that start with `#` from a message at `--continue`.

### Git could not make the commit

- **"git could not start the cherry-pick."** Git's message says why, for example a file that git does not track and that is in the way. Nothing has changed. Correct it and run `port` again.
- **"git applied the change and could not make the commit."** For example, a hook refused it or the signature failed. The files are staged. Correct what git says, then run `git cherry-pick --continue` and `verify HEAD`.

## What `verify` says

`verify` is an aid for the person who reviews a port. It converts the extension's change again and compares one core commit with it, file by file:

| It says | It means |
| --- | --- |
| **the extension's** | The file is exactly the converted file, or both removed it. Core had nothing of its own in it. |
| **merged** | The file is exactly what git makes of core's file and the extension's change, without a conflict. |
| **to read** | Anything else, with the reason in a few words. |

| Reason | What happened, most likely |
| --- | --- |
| a person or git decided | Both sides changed the same place, or one of them deleted the file. |
| has conflict marks | A collision was committed without being resolved. |
| the extension's change to this file is not in the commit | Core's file was kept, or git put the change into a file that core moved. |
| not part of the extension's change | A person added this, or git followed a file to its new place. |
| differs from both | Git could have merged this file alone, and the commit has something else. |

It does not look for moved files. When core moved one, the old place and the new one are both on the list.

Below that it lists the names of new classes, any other change to the tool's own tables and settings, and what a person must still do. **Read the names even when no file is to be read:** they cannot change after a release. The exit code is 0 when no file is to be read, and 1 otherwise. It is also 1 when the same change was in core before. For the port of a branch that is not merged, one more line says so; that changes neither the answers nor the exit code.

What it does not tell:

- Whether the extension's change is right, and whether it works in core. Git compares lines, not meaning.
- Anything about the other commits of the pull request. GitHub shows them.
- Whether the message and the author are the extension's.
- Whether the tool in your checkout is the reviewed one. So check out trunk, and run `verify` there: `git fetch origin pull/<number>/head`, find the port's commit with `git log FETCH_HEAD`, and give that to `verify`. It takes the names from the commit that it checks, and the rules and settings from your checkout.

A name row that an *earlier* commit changed is part of what the port was made on. `verify` still shows the name that each new class got.

For **the import**, `verify` makes the import again. "Identical to the tool's output" on the merge of the import means: every commit of the import is what the tool makes, with its message, author and date; the merge had no conflict and adds nothing; and nothing stops the real import. The first check after an update of the tool, of PHP or of TypeScript converts everything again, about 20 minutes. After that it takes seconds. After an update of the tool, `verify` can also say that the tool makes another import now. It names the files that differ, and how to check the import with the tool as it was. The import works in a private folder, `~/.cache/woopayments-port` or the one in `WOOPAYMENTS_PORT_WORKSHOP`. You can delete it at any time. `doctor`, `port`, `list` and `verify` on a port do not use it.

## Known limits

- **Comments keep old class names in free text,** such as "Instance of WC_Payments_Account." The rules change only names behind a doc tag that they know, and only up to the end of the tag's line. An old name behind any other tag is on the list for a person. Tags that hold free text, such as `@todo`, do not count.
- `list` decides by the files that a change touches. When the rules leave nothing of a change, `port` says that there is nothing to port, and `list` goes on naming it. `port` prints the command that records it.
- Your git settings count when git merges. With unusual ones, `verify` can list a merged file as one to read.
- Git can take a new class for a renamed old one when the two look alike, and carry core's change from the old file into the new one. `verify` lists both files.
- Sparse checkouts, and folders that are links, were never tried.

## From zero to trust

This path ends with you knowing what the tool does and why you can rely on it. To see what the commands print before you run any, read [tests/fixtures/output/](tests/fixtures/output). The times for commands were measured on a laptop; the times for reading are estimates.

1. **Read the stages** (30 minutes): [src/Cli/Commands/Port.php](src/Cli/Commands/Port.php) and [Verify.php](src/Cli/Commands/Verify.php), then the classes they name in [src/Stages/](src/Stages).
2. **Run the tests** (about 6 minutes). `composer check --working-dir=tools/woopayments-port` runs the coding standard, PHPStan and all tests. The last ones port pull requests between two small repositories. One test converts a commit of the real extension. It needs `WOOPAYMENTS_PORT_EXTENSION`, and says that it was skipped without it.
3. **Read the rules page** (20 minutes): [docs/RULES.md](docs/RULES.md).
4. **See the rules at work** (10 minutes). Pick a file you know from the extension:

   ```sh
   tools/woopayments-port/bin/woopayments-port explain includes/class-wc-payments-account.php dd56d4ab8b1084ee117e848e60df5ec3ffbb5177
   ```

5. **Get the known result** (seconds). Version 2.0.0 prints tree `ab75702a2b9251636f25d6ab5970364e68deacdb` here, on any machine. `doctor` checks this too:

   ```sh
   tools/woopayments-port/bin/woopayments-port rewrite 85da8d411fec6de155043890bb5ea6bed3945e1c
   ```

6. **Make the import yourself** (from 5 minutes to more than 20, depending on the machine; it prints how far it is). First `import --dry-run`, then `import --practice`, then the `git merge` command it prints. The dry run ends with the reasons why the real import would stop. The practice result shows how the tool works, but do not use it: `verify` refuses the merge.
7. **Port a pull request** (seconds) on a branch you can throw away, and run `verify HEAD`. Now change a line, commit with `git commit --amend`, and run it again: that file is now one to read.
8. **Read the rules' code** (1 hour): [src/Rewrite/Rules/](src/Rewrite/Rules), next to the examples in [tests/fixtures/rules/](tests/fixtures/rules).

[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) says how the parts fit together.

## Review the names

A class name cannot change after a release, so the names deserve the most time. [data/name-table.json](data/name-table.json) has one line for each class: the old name, the new name below the root namespace, the file it comes from, and `how` the name came about.

- `"how": "rules"`: the rules in [src/Names/NameProposer.php](src/Names/NameProposer.php) give this name for this class and file, with the lists in `config/names.json`. A test makes each of these names again.
- `"how": "by hand"`: a person chose the name, and `why` has the reason. The same test checks that the rules give something else, so the mark is never there by mistake.
- `"how": "left out"`: core does not get this class, because `removed_from_core` in `config/layout.json` has its file. The row has no name, nobody needs to approve it, and the old name is not kept working. The tool stops when the table and that list do not agree.
- `"approved": true`: someone read this name and approved it. A row without it waits, and while one waits, the import stops with the first ten names and their number. Whoever approves a name adds the field, so the diff shows which names an approval covers. No other value is allowed. The tests need no approval. After the import nothing asks for this field. The names that a port brings are reviewed in its pull request, and `verify` prints each one.

`data/name-table-tests.json` has the tests. Their names can still change later, because nothing outside core uses them: read the ones by hand and move on. [src/Names/TestNameProposer.php](src/Names/TestNameProposer.php) has the rule.

Review the others in this order:

1. The names set by hand. Find them with `grep '"by hand"' tools/woopayments-port/data/name-table*.json`. There are few, and each is a decision.
2. `config/names.json`: the folders that get another namespace, each with a reason. One line there decides many names.
3. The rest of the table, by namespace. You do not need to check how a name was made. Ask whether it reads well next to its neighbors.

To change a name before the import, edit its row, set `how` to `by hand` and add `why`. For a class that a port would add, put such a row into `data/name-table.json`, or for a test into `data/name-table-tests.json`, in a pull request of its own, and port after that is merged. The reviewers then see it as the decision that it is.

## Lines that are wrong in core

**The field `in_core` in `config/exceptions.json` says that a line is wrong in core.** The tool leaves these lines as they are. `"wrong"` in product code stops the import until the extension changes the line. `"repair"` does not stop it: the extension needs the line as it is, and people change it in core. The text for the import's pull request lists all of them.

**How to choose for a new row.** Ask what the line does once it is in core, at its new place and as a part of WooCommerce:

- It does the right thing. Leave `in_core` out. Most rows are like this.
- It does not, and the extension can write it another way that works in both places: `"wrong"`.
- It does not, and the extension needs the line as it is: `"repair"`.

## When the extension has moved on before the import

Each new commit of the extension can bring code that needs a row. The import converts every commit and takes 20 minutes or more, so find the rows first, in this order:

1. Run `git fetch origin` in your clone of the extension, and set `import_tip` in `config/extension.json` to the new commit.
2. Run `doctor`. It names each line at the tip that no rule covers (seconds). Add a row for each to the list in `config/exceptions.json` that it names, with a reason that you checked, and choose `in_core` as above.
3. Run `doctor` again. Once no line is left, it shows the rows for new classes. A class goes into `data/name-table.json`. **A test or a helper of the tests goes into `data/name-table-tests.json`.**
4. Run `rewrite <tip>`. It must name no class without a row, and it lists what people must repair by hand.
5. Commit the files, and run `import --dry-run`. It checks the rows of the tip first and stops there when one is missing.

**An older commit can have another form of the same line, and that form needs a row of its own.** `doctor` looks only at the tip, so this shows first in the import. The message names the commit. Add the row, and run `rewrite` with that commit until it passes, before the import runs again.

## What the generated files expect from core

The tool keeps old class names working: with a line below each class, and with the map `Legacy/OldNames.php`. An old name whose class has a parent that is not loaded, such as one of WooCommerce Subscriptions, does not exist, as in the extension. **People write the start of the built-in in core.** It must bring:

- **The constant `WCPAY_BUILTIN_RUNTIME`**, defined before the first class of the built-in loads. **It is required.** Without it no old name works, and the built-in's own static hooks use old names, so they would fail too. The tool does not define it.
- **A call to `OldNames::register()`**, so that an old name also works when nothing has loaded its class yet. It goes in front of the autoloaders that are there at that moment. The extension has no such call.
- **Core's autoloader**, which must find the classes in `src/Internal/WooPayments`, because the includes of class files are gone.
- **Three constants that the extension's main file defines**, because core does not get that file: `WCPAY_ABSPATH` is WooCommerce's own folder, with a slash at the end, and the paths that the tool corrects count from it. `WCPAY_PLUGIN_FILE` is `WC_PLUGIN_FILE`. `WCPAY_MIN_WC_ADMIN_VERSION` has the value from the main file. When carried code begins to use something else that only the main file declares, the tool stops. Then the start must declare it too, and `declared_by_the_start` in `config/rewriter.json` gets a row.

There is no switch to turn old names off while the built-in runs, for the same reason.

**After the import, people change these things by hand, once.** `import` prints the first. The patch is in this folder, and the tool never applies it:

- **`.git-blame-ignore-revs` and a note in `AGENTS.md`**, so that `git blame` skips the commit that renames, and engineers and agents find the maps from old to new.
- **A test suite of its own in core's `phpunit.xml`**, with the start-up that the tests need. Until it exists, core's other suites must leave the folder of these tests out, [from the import on](#what-the-import-pull-request-needs-besides-the-tools-output). The extension's `tests/unit/bootstrap.php` comes along as a reference and cannot run in core: it starts WordPress itself. Core's bootstrap must turn the built-in on and declare what that file declares, such as `wcpay_get_test_container()`.
- **What only works in a plugin of its own.** Core's start-up code takes the place of the extension's main file. Look at each hit of `grep -rnE 'register_(de)?activation_hook|plugin_basename|get_plugin_data|declare_compatibility' plugins/woocommerce/src/Internal/WooPayments plugins/woocommerce/includes/woopayments`. The tool leaves such calls as they are.
- [docs/after-the-import-version.patch](docs/after-the-import-version.patch): which version the code says it is at.

Later ports keep the changes above, and stop with a conflict when the extension changes the same lines.

**The extension's main file stays in the extension.** The version and two other values that the code reads from its header are in the class `Legacy/ExtensionHeader.php`. The tool writes it at the import and again at each port that changes one of them. **When a port touches the main file in any way, a note shows the changed lines,** in the output and in the text for the pull request, because the start in core may need the same change. `list` names such a change also when it touches nothing else.

**Scripts, styles, images and fonts need no change by hand in PHP.** They go where WooCommerce keeps its own, and the class `AssetLocator` gets a table with these places:

| In the extension | In core, below `plugins/woocommerce/` | The browser gets |
| --- | --- | --- |
| `assets/images/` | `assets/images/woopayments/` | the same file |
| `assets/fonts/` | `assets/fonts/` | the same file |
| `assets/css/admin.css`, `success.css` | `client/legacy/css/woopayments-admin.scss`, `woopayments-success.scss` | `assets/css/woopayments-admin.css`, `woopayments-success.css`, and `-rtl.css` beside each. Core's build makes them. |
| `includes/subscriptions/assets/`, one stylesheet and one script | `client/legacy/css/` and `client/legacy/js/admin/`, both as `woopayments-subscriptions-plugin-page` | `assets/css/` and `assets/js/admin/`, from core's build |
| `client/`, built to `dist/` | `client/woopayments/` | `assets/client/woopayments/`. The client's build in core must write there. |

[docs/RULES.md](docs/RULES.md#what-a-port-makes-of-a-changed-image-font-or-stylesheet) says what a later change to each of these becomes.

## What the import pull request needs besides the tool's output

The tool decides none of this. These are decisions for core's maintainers, and they belong **in the pull request of the import itself**, as commits after the merge that brings it in, reviewed like any other code. A day later is too late: without the first one, most of core's own tests stop running for everybody who works on trunk. `import` prints the same list at its end. In a rehearsal, CI did not show the last three, so run those checks by hand too.

- **PHPUnit:** keep the carried PHP tests, `plugins/woocommerce/tests/php/src/Internal/WooPayments`, out of core's suites in `phpunit.xml` until they have a start-up of their own, or bring that start-up in the same pull request: otherwise the first of them that reads `WCPAY_ABSPATH` ends the process, and core's own PHPUnit jobs fail for every later pull request.
- **PHPStan, PHPCS and ESLint:** decide how each one treats the carried folders, because all three fail on them; PHPStan then fails for every later pull request that changes PHP, and whoever edits a carried PHP file gets its old errors.
- **Stylelint, and ESLint for plain scripts:** leave the carried files in `plugins/woocommerce/client/legacy/` out, with the pattern `css/woopayments-*.scss` in `ignoreFiles` of its `.stylelintrc` and the line `js/admin/woopayments-*.js` in `globalIgnores` of its `eslint.config.mjs`, because both find errors in them, nearly all about spacing; the automatic fix is no way out: in a trial, 27 of the extension's 58 past changes to these stylesheets collided with a corrected copy.
- **Jest for the carried client:** give its settings a stand-in for images that answers with the address as the client writes it, `assets/images/...`; that is a file of 13 lines and one line in `jest.config.js`. The extension's own stand-in counts from the folder where Jest runs, and with it 19 expected addresses in five test files are wrong in core.
- **Lines that a person corrects:** make the corrections that the text for this pull request lists, from the rows with `in_core` in `config/exceptions.json`. One is easy to miss, because only its test fails: the address of `visa.svg` in the test of the order success page.
- **`.gitignore`:** make an exception for `plugins/woocommerce/src/Internal/WooPayments/Vendor/`, because on a Mac core's rule `vendor/` hides new files there.
- **New functions:** decide whether `plugins/woocommerce/bin/check-new-functions.php` skips `plugins/woocommerce/includes/woopayments/`, because core allows no new global functions and this check finds the carried ones.
- **Email templates:** decide how PHPCS treats the carried templates with `ipp-receipt` in their names, because they lie among core's own in `plugins/woocommerce/templates/emails/` and it finds errors in them.
- **Markdown:** decide whether Markdown lint skips the carried folders, because it finds mistakes in most of their Markdown files.

**Have one more pull request ready to follow at once: a CI job that checks the carried code by the extension's own rules.** From the import on, people edit this code in core, and until that job is there nothing checks what core's rules leave out.

Measured in a rehearsal: the carried PHP code passes its own rules inside core (the extension's PHPCS ruleset, adapted for the conversion, finds nothing, and PHPStan at the extension's level finds nothing beyond a baseline of its own), so leaving it out of core's rules need not mean leaving it unchecked.

## After the import

The import runs once. When it is in trunk and nobody needs to check it with `verify` any more, delete its code. Ports do not use it:

- `src/Import/`, `tests/EndToEnd/ImportTest.php`, `tests/fixtures/output/import.txt`, the test of `HistoryStream` in `tests/Unit/ToolTest.php`, and `prerequisites/`;
- each line in `src/` that ends with `// Import only.`, with the `use` line it needs;
- `open` in `config/layout.json`, with its note `about_open`;
- `import_base`, `prerequisites`, `must_be_there` and `must_be_gone` in `config/extension.json`. `import_tip` stays: `list` starts there;
- the patch in `docs/`, once it is applied;
- what the README, `REVIEW.md` and `docs/` say about it. Run `ACCEPT=1 composer test` once, because the help and `doctor` print less. The rest then passes `composer check`.

## Change a rule

1. Add or change an example: `tests/fixtures/rules/<rule>/<case>/before.php` and `case.json`. For a stylesheet it is `before.css`.
2. Change the rule in `src/Rewrite/Rules/`. A rule only lists edits; it never sees the edits of others.
3. Run `ACCEPT=1 composer test`. It writes the new `after.php` files, the expected tree in `tests/fixtures/core` and what the commands print in `tests/fixtures/output`. **Review them with `git diff`.**
4. Run `composer docs`, then `composer check`.
5. Run `rewrite <commit> --export <folder>` before and after your change and compare the folders. This shows the effect on the real extension. When the known result changes, `doctor` says so; put the new tree into `config/extension.json` and above.

After the import, a rule change also changes files that no pull request touched, and the next port will contain those changes. So change rules before the import, or port the effect in a commit of its own.

## Configuration and data

Changes to these files are decisions. Review them like code. The tests check that this table names every file. [src/Schema.php](src/Schema.php) has the form of each: a key it does not know or a value of another kind stops every command that reads the file, so a typing error cannot turn a check off.

| File | What it is | Who must review it |
| --- | --- | --- |
| `config/extension.json` | The extension's repository, the commits of the import, the known result, the patches the extension needs first, what must be there or gone first (each with the reason), and whether a WooCommerce release has the built-in yet (this decides what a changelog entry looks like). | Whoever makes the import or the release. |
| `config/layout.json` | Which files come into core, where they go, and which files core removes or makes itself, each with a reason. Any row of `open`, the places that are not settled yet, stops the import. | An engineer who knows the built-in. |
| `config/names.json` | The lists behind the naming rules. | Everyone who reviews names. |
| `config/rewriter.json` | Namespaces and constants, core's test base class and its properties, the extension's class for scripts, styles and images with its methods and the places that these files have in core, what the code reads from the header of the extension's main file, what core's start must declare, and where core has its templates and its version. | An engineer who knows the extension's start-up. |
| `config/exceptions.json` | Lines of the extension that a person has judged, each with the reason. `left_out_classes` also has what core gets instead of the lines that use a class that core leaves out. | An engineer who knows the extension. |
| `data/name-table.json` | The new name of each class at the import, and which classes core leaves out. | Core and WooPayments engineers together. |
| `data/name-table-history-rows.json` | Names of classes that existed at the import base and were gone when the main table was made. | The same people; quick, because these classes are gone later. |
| `data/name-table-tests.json` | The same for the tests and their helpers. Each row has the full new name. | A quick read of the ones by hand. |
| `data/name-table-pr-*.json` | Names of classes that a port added, proposed by the rules. | The reviewers of that port. |
| `data/reference-exceptions.json` | Texts in old messages that look like a reference and are not, each with its reason. | A quick read. |
| `prerequisites/container-class-names.patch` | A change the extension needs first: its container must find a service under every name of its class. This is the product code of the extension's own change. **If that change is edited before it is merged, make this file again** from the merged commit, with `git diff`. Leave it here until after the import. | WooPayments engineers, as a pull request in the extension. |
| `templates/OldNames.php.template` | The generated class with the map of old names. It ships with WooCommerce. | Core engineers. |
| `templates/ExtensionHeader.php.template` | The generated class with the version and two other values from the header of the extension's main file. It ships with WooCommerce. | Core engineers. |

## Dependencies

The pull request that adds this tool needs two things besides this folder:

- **`tools/woopayments-port` in `pnpm-workspace.yaml`** in core's top folder, because the tools there are listed one by one and CI runs no check of a folder that is not on the list.
- **The `pnpm-lock.yaml`** that `pnpm install` then writes. That change makes CI run the jobs of every project once.

**There is no `changelog/` folder here on purpose:** this is a development tool that does not ship and is deleted when the ports end, and a port that adds a row to the name table must not need a second changelog entry for that. Core's check asks for an entry only in a package that has the changelog tool in its `composer.json`. Core's Markdown lint passes without a line in `.markdownlintignore`.

The test job in `package.json` has the type `unit` and not `unit:php`. For `unit:php`, core's CI puts PHP 7.4 on the machine, and only tests inside `wp-env` can choose another version. This tool needs 8.1 and no WordPress. For `unit`, CI installs no PHP, and the job runs on the newer one that the machine has.

[`nikic/php-parser`](https://github.com/nikic/PHP-Parser) finds things in PHP code, and `composer.lock` pins it. The parser of [TypeScript](https://github.com/microsoft/TypeScript) finds the translation calls in scripts. Core's workspace has it anyway, and core's lockfile pins it. The tool then edits the original text, so formatting stays.

When core moves to another version of TypeScript, nothing here has to change. The tool only asks where the calls are.
