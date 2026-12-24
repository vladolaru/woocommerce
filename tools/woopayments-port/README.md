# WooPayments port tool

This tool takes the extension's code and history and writes them the way core needs them, with core's folders, namespaces and class names. After the first import it does the same for one extension pull request at a time.

You are probably here because a pull request was made with it. **Review this folder instead of the thousands of files it writes.** The same input always gives the same output, and one command checks any commit against the tool. [REVIEW.md](REVIEW.md) is a checklist for whoever approves.

> The import needs the changes in [prerequisites/](prerequisites) in the extension, nothing of `must_be_gone` in `config/extension.json` in it, and no row under `open` in `config/layout.json`. `doctor` lists what is missing. `import --practice` shows how the tool works before that.

## What it does, and what it does not

- It **moves** files, **renames** classes and namespaces, and corrects what refers to them. Old class names can keep working. [docs/RULES.md](docs/RULES.md) has every rule with an example.
- It **keeps** the original authors, dates and messages. References in messages change, because GitHub would close core's own issue 123 for a `Fixes #123` and leave a mark on the extension's issues at every push. This was tried out, and only links to `redirect.github.com` do neither.
- It **writes the text for the pull request**, because in a trial with 328 changes, 74 ports had something in them that a person must look at, and every reviewer should find that in the same place.
- It **writes the changelog entry**, because core takes no pull request without one, and the extension's own words can be wrong there: a note for developers would be published to merchants.
- It **does not** judge, reformat or improve code. It does not know what a change means.
- It **corrects only PHP.** Scripts and stylesheets move as they are. The tool lists the relative paths in them that no longer lead to the same file, and people repair those in core. The same list has the heredocs in PHP that hold an old class name, because such a text can be code.
- It **stops** at code it has no rule for, and names the file, the line and what to do. See [When the tool stops](#when-the-tool-stops).
- It **stops** when code that core carries uses a class, function, constant or file that core removes. The import stops for any such use, a port for one that it would add. Today core removes one file, the template of a survey that only the extension's Plugins page needs.
- It **sets `@version`** in a template that a port adds or changes to WooCommerce's version, because core asks for that. The import leaves these lines as they are.
- It **does not** keep track of what core changes in the code afterwards. When both sides changed the same lines, a person decides.

**This tool proves the text, not the behavior.** It can show that a commit is exactly what the rules make of an extension commit. It cannot show that the result runs. Loading the code in a store and passing its tests there is a separate step, and it is required before anything is merged. Nothing in this folder does it or replaces it.

## Safety

These are the promises. Each has a test in [tests/EndToEnd/](tests/EndToEnd), most of them in `SafetyTest.php`, and all code that can add a branch or a commit to your checkout is in one class, [src/Git/Checkout.php](src/Git/Checkout.php).

- It never pushes and never opens a pull request. It prints the commands for you.
- It never rewrites history and never moves an existing branch. It adds a new branch.
- It refuses a checkout with uncommitted changes.
- It refuses to port the same extension commit twice, unless you pass `--force`.
- With `--dry-run` it works everything out, shows it, and writes nothing to the checkout.
- Your git hooks do not run, and your own git settings and attributes do not change the result. When git still finds other conflicts than the tool, because of attributes in `.git/info`, the port stops.
- `verify` works out by itself which extension change a commit must hold. It does not believe the commit.

The work happens in a private repository outside your checkout, also in a dry run. By default it is in `~/.cache/woopayments-port`, or in `$XDG_CACHE_HOME`. The first run says so and prints the folder. To have it elsewhere, set `WOOPAYMENTS_PORT_WORKSHOP` to a full path. `doctor` shows the folder and whether you can delete it. You can, except while a port with conflicts waits for `port --continue`.

Two commands write files besides that: `pull-requests` updates `data/pull-numbers.json`, and `rewrite --export` fills a new folder that you name. While it runs, the tool also uses unnamed temporary files of your system.

## Set up

You need PHP 8.1 or newer, Composer, git 2.45 or newer, and about 2 GB of free memory. **This folder must be committed in your core checkout, unchanged.** `import`, `port`, `port --continue` and `verify` compare its files with the current commit, one by one, and stop when one differs, is missing or is new, also when git ignores it. Otherwise a local change to a rule would change the result and its check alike. The documents, the tests and `vendor/` may differ. The checkout needs core's whole history: a clone made with `--depth` is refused.

```sh
composer install --working-dir=tools/woopayments-port
tools/woopayments-port/bin/woopayments-port list     # the first time, this downloads the extension's whole history, about 100 MB
tools/woopayments-port/bin/woopayments-port doctor   # says "ok" or what to do, line by line
```

To work **without GitHub**, or with an extension change that is not pushed, give the tool a clone on your machine. Everything works and gives the same commits, because the clone's address is not part of the result. Only `pull-requests` always asks GitHub.

```sh
export WOOPAYMENTS_PORT_EXTENSION=/path/to/woocommerce-payments   # its branch develop must be up to date
```

The tool sets no time limit on a download. If your connection hangs, stop it with Ctrl-C and run the command again: it starts over. A stopped download leaves up to 100 MB in the work folder, which goes away when you delete that folder. Without a network, commands stop with git's message; `--offline` uses what was fetched last.

If the work folder is ever damaged, for example after a kill in the middle of a run, delete the folder that `doctor` shows and run the command again.

## Commands

The tool works on the core checkout it sits in. Every command has `--help` and `--json`. Commands that read the extension fetch it first, and take `--offline` to use what was fetched last.

| Command | What it is for |
| --- | --- |
| `doctor` | Can the tool run here? It says what to do about each problem. |
| `port <pull request>` | Ports one extension pull request as one commit on a new branch. `--dry-run` shows files, message and conflicts first. `--markdown` prints the text for the pull request. `--continue` finishes after you resolved conflicts. `--branch-of <commit>` ports an unmerged branch as one commit. |
| `list` | Which extension commits are not in core yet, and is any there twice? It reads the trailers of core's commits. Commits that only touch code the built-in has removed are listed apart: there is nothing to port, but decide whether the code that replaced it needs the same change. |
| `verify <core commit>` | Are the files of this commit exactly what the tool makes? If not, which lines did a person change? It takes a port, a commit of the import, or the merge that brings the import in. It prints the extension commits it checked against, and where it read the extension's main branch. A change that is not merged there is a finding; `--unmerged` accepts that and checks only the files. [What each "yes" proves](#what-each-yes-proves) says what it does not check. |
| `explain <file>` | Why did this line change? Every change in one file, with the rule, before and after. |
| `rewrite <extension commit>` | Rewrites the whole extension, prints the git tree, and lists uses of removed code, broken paths outside PHP and old class names in heredocs. `--export <folder>` writes the files so you can look at them. |
| `import` | The first import: history, rules, later commits and removals, on a new branch. `--dry-run` also lists what stops the real one. `--practice` makes the branch anyway; its last commit says so, and `verify` refuses it. |
| `pull-requests` | Adds the extension's newest pull request numbers to the list the message rules use. |

| Exit code | Meaning |
| ---: | --- |
| 0 | Done, or nothing wrong. |
| 1 | A check found something, and lists it (`verify`, `list`, `doctor`, `import --dry-run`). |
| 2 | The command line was wrong. |
| 3 | The tool stopped because it could not go on safely. The message says why and what to do. |
| 4 | A port has conflicts that a person must resolve. |

## From zero to trust

This path ends with you knowing that a commit is exactly what the tool makes, and what every rule does. To see what the commands print before you run any, read [tests/fixtures/output/](tests/fixtures/output). Run the path in a core checkout with this folder committed, on a branch you can throw away. The times for commands were measured on a laptop; the times for reading are estimates.

1. **Run the tests** (about 4 minutes). `composer check --working-dir=tools/woopayments-port` runs the coding standard, PHPStan and all tests. The last ones port pull requests between two small repositories.
2. **Read the rules page** (20 minutes): [docs/RULES.md](docs/RULES.md).
3. **See the rules at work** (10 minutes). Pick a file you know from the extension:

   ```sh
   tools/woopayments-port/bin/woopayments-port explain includes/class-wc-payments-account.php dd56d4ab8b1084ee117e848e60df5ec3ffbb5177
   ```

4. **Get the known result** (seconds). Version 1.3.0 prints tree `7ab85ff0f81ae5439e959afb48c5ac84a849b6c2` here, on any machine. `doctor` checks this too:

   ```sh
   tools/woopayments-port/bin/woopayments-port rewrite 85da8d411fec6de155043890bb5ea6bed3945e1c
   ```

5. **Make the import yourself** (about 5 minutes, and 11 on a busy machine). First `import --dry-run`, then `import --practice`, then the `git merge` command it prints. The dry run ends with the reasons why the real import would stop. The practice result shows how the tool works, but do not use it: `verify` refuses the merge, even when someone takes the warning out of its message.
6. **Port a pull request** (seconds). `list` shows candidates. Run `port <number> --dry-run`, then `port <number>`.
7. **Check that commit.** `verify HEAD` must say "Identical to the tool's output, file by file". Now change a line, commit with `git commit --amend`, and run it again: it shows your line and nothing else. To check many commits, use a loop: `for c in $(git rev-list <range>); do tools/woopayments-port/bin/woopayments-port verify $c --offline || echo "look at $c"; done`. It names every commit with a difference, a false trailer or an extension change that is not merged.
8. **Read the rules' code** (1 hour): [src/Rewrite/Rules/](src/Rewrite/Rules), next to the examples in [tests/fixtures/rules/](tests/fixtures/rules).

[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) says how the parts fit together.

## Review the names

A class name cannot change after a release, so the names deserve the most time. [data/name-table.json](data/name-table.json) has one line for each class: the old name, the new name below the root namespace, the file it comes from, and `how` the name came about.

- `"how": "rules"`: the rules in [src/Names/NameProposer.php](src/Names/NameProposer.php) give this name for this class and file, with the lists in `config/names.json`. A test makes each of these names again.
- `"how": "by hand"`: a person chose the name, and `why` has the reason. The same test checks that the rules give something else, so the mark is never there by mistake.

Review them in this order:

1. The names set by hand. Find them with `grep '"by hand"' tools/woopayments-port/data/name-table*.json`. There are few, and each is a decision.
2. `config/names.json`: the folders that get another namespace, each with a reason. One line there decides many names.
3. The rest of the table, by namespace. You do not need to check how a name was made. Ask whether it reads well next to its neighbors.

To change a name before the import, edit its row, set `how` to `by hand` and add `why`. For a class that a port would add, put such a row into `data/name-table.json` in a pull request of its own, and port after that. `verify` accepts no other way, because a name that arrives with a port looks as if the rules had made it.

## When the tool stops

The message lists every place at once, with the file, the line, the code and what to do. There are two ways on:

1. **Write the code another way in the extension.** This is the better one: the extension keeps working, and the next person has no exception to read.
2. **Add the line to `config/exceptions.json` with a reason.** Each list in that file says one thing about its lines, and the message names the list. An exception holds for one line of one file. When that line changes, the tool stops again.

**Uses of removed code** are a list of their own, `removed_code`. A row there does not make the code work. It says that a person knows what happens when this line runs without the removed code, and accepts it for now.

Entries whose reason starts with "NOT RIGHT IN CORE" are known to be wrong after the import. The tool leaves these lines as they are. One in product code stops the import until the extension changes it. One in the extension's tests does not; people repair those in core.

## Port a pull request

1. `port <number> --dry-run` shows what will happen. Read the lines that start with "For a person".
2. `port <number>` makes the branch and the commit.
3. With conflicts, the tool stops with the conflicts in your files. Resolve them, stage the files, and run `port --continue`. It refuses files that still have conflict marks in them.
4. Run the printed commands to push and open the pull request. Fill in the testing steps: the tool does not know them.

Port in the order of `list` when you can. If you port a later change first, git may ask you to resolve a conflict that contains lines of the earlier, unported change. Leave those lines out.

A port names only the classes that its own change adds, in a file of its own. When an earlier change that is not ported yet adds other classes, the port says so. Two ports made side by side can be merged in any order. If their files give one class two names, every command stops and names both files. When each adds a class, git can report a conflict in `Legacy/OldNames.php`, because their new lines are neighbors. Keep both lines.

A clean port is committed without your commit signature. After `--continue` git signs as you have set it up.

[docs/MERGING.md](docs/MERGING.md) says how to merge a port and the import, and what breaks otherwise.

## Make the import again

The import depends only on this folder and the extension commits named in `config/extension.json`. To check an import pull request, find the commit on its branch that merges the import, check it out, and run `verify HEAD`. That makes the import again and compares. Of the two parents of that commit, `HEAD^1` is core before the import, with this folder in it, and `HEAD^2` is the last commit of the import.

## What each "yes" proves

Read this before you sign. Every line under "It proves" has a test in [tests/EndToEnd/](tests/EndToEnd). Every line under "It does not prove" is on the checklist in [REVIEW.md](REVIEW.md).

| The tool says | It proves | It does not prove |
| --- | --- | --- |
| `verify` on a port: **"Identical to the tool's output"** | Every file, its mode included, is what the committed tool in your checkout makes of one extension change on top of the commit's parent.<br>That change is all of its pull request, or all of its branch, and it is on the extension's main branch.<br>The lines with the pull request and the start of the branch are true.<br>The names of new classes are the ones that the rules give, and no other row of the name table changed.<br>All PHP that the rules wrote is valid PHP. | That the extension's change is right, or that it works in core.<br>That "Read from" names the real repository. You may have set another.<br>That the names are good.<br>That the message and the author are right. It prints the extension's own title to compare; merging on GitHub changes the message.<br>That your copy of the tool is the reviewed one: compare "Checked with" and the folder with trunk. It does not look into `vendor/`.<br>That nothing fell into a gap that [docs/RULES.md](docs/RULES.md) lists under "What the rules do not see". |
| `verify` on the merge of the import: **"Identical to the tool's output"** | The same for every commit of the import, now with messages, authors and dates: the whole import was made again and has the same id.<br>The merge adds nothing to core and the import.<br>Nothing stops the real import; see the last row. | The same as above, for the whole extension.<br>That later commits on the pull request are harmless.<br>That the lines marked "NOT RIGHT IN CORE" in tests and the broken paths outside PHP are repaired. |
| `doctor`: **"ok" on every line** | PHP, git and the parser fit, and the tool's files are the committed ones.<br>The checkout is clean.<br>The known result comes out again, so this machine gives the same files as others.<br>Nothing stops the real import; see the last row. | That the extension is up to date here. `doctor` fetches nothing.<br>That your next port has no conflicts. |
| `port`: **"Committed"**, without a conflict | The commit is one change on top of the commit you had checked out, with the extension's author and date.<br>It is not in this history already.<br>Git found no line that both sides changed.<br>The change adds no use of removed code. | That both sides still fit together. Git compares lines, not meaning.<br>That the parts under "Not ported" can stay out.<br>That the changelog entry suits merchants. |
| `import` without `--practice`: **"The import is on the new branch"** | The base and the tip are on the extension's main branch.<br>The tip has the prerequisites, letter by letter.<br>What the extension must remove first is gone from the tip: each text or file under `must_be_gone` in `config/extension.json`. The import base had each of them.<br>Every class has a row in the name table, and every number in a message is known.<br>Every place in core is settled: `open` in `config/layout.json` is empty.<br>No reason is an open question, no product line is marked as wrong in core, and nothing uses removed code. | That the tip is the one you want.<br>That nothing else of the bundled subscriptions engine is left. The tool looks only for the listed traces.<br>That the prerequisites do their job. |

## What the generated files expect from core

The tool writes files that keep old class names working: a line below each class, the map `Legacy/OldNames.php`, and `Legacy/register-old-names.php`. **How core starts the built-in is decided elsewhere; the tool only generates these files.** They expect:

- **The constant `WCPAY_BUILTIN_RUNTIME`**, defined before the first class of the built-in loads. **It is required.** Without it no old name works, and the built-in's own static hooks use old names, so they would fail too. The tool does not define it. Who does: decided elsewhere.
- **A call to `OldNames::register()`**, so that an old name also works when nothing has loaded its class yet. The import adds this call to the extension's main file, right after its autoloader. `Legacy/register-old-names.php` makes the same call, for a start-up that does not run that file. Nothing in the generated code loads it. Which of the two core uses: decided elsewhere.
- **Core's autoloader**, which must find the classes in `src/Internal/WooPayments`, because the includes of class files are gone.

There is no switch to turn old names off while the built-in runs, for the same reason.

**Two carried files need a change by hand, once, after the import.** Each is a small patch in this folder. The tool never applies it:

- [docs/after-the-import-assets.patch](docs/after-the-import-assets.patch): where core serves scripts, styles and images from. Until it is applied, the class `AssetLocator` still answers with the extension's folders. The tool checks that every name given to that class is a file of the extension. It cannot check where core serves it.
- [docs/after-the-import-version.patch](docs/after-the-import-version.patch): which version the code says it is at.

Both count on `WCPAY_ABSPATH` being the folder `plugins/woocommerce/woopayments/`, with a slash at the end. The paths that the tool corrects count on it too. Later ports keep these changes, and stop with a conflict when the extension changes the same lines.

## After the import

The import runs once. When it is merged and nobody needs to check it with `verify` any more, delete its code. Ports do not use it:

- `src/Import/`, `tests/EndToEnd/ImportTest.php`, `tests/fixtures/output/import.txt`, the test of `HistoryStream` in `tests/Unit/ToolTest.php`, the entry `Import/ImportCheck.php` in `tests/EndToEnd/SafetyTest.php`, and `prerequisites/`;
- each line in `src/` that ends with `// Import only.`, with the `use` line it needs;
- `open` in `config/layout.json`, with its note;
- `import_base`, `prerequisites` and `must_be_gone` in `config/extension.json`. `import_tip` stays: `list` starts there;
- the two patches in `docs/`, once they are applied;
- what the README, `REVIEW.md` and `docs/` say about it. Run `ACCEPT=1 composer test` once, because the help and `doctor` print less. The rest then passes `composer check`.

## Change a rule

1. Add or change an example: `tests/fixtures/rules/<rule>/<case>/before.php` and `case.json`.
2. Change the rule in `src/Rewrite/Rules/`. A rule only lists edits; it never sees the edits of others.
3. Run `ACCEPT=1 composer test`. It writes the new `after.php` files, the expected tree in `tests/fixtures/core` and what the commands print in `tests/fixtures/output`. **Review them with `git diff`.**
4. Run `composer docs`, then `composer check`.
5. Run `rewrite <commit> --export <folder>` before and after your change and compare the folders. This shows the effect on the real extension. When the known result changes, `doctor` says so; put the new tree into `config/extension.json` and above.

After the import is in core, a rule change also changes files that no pull request touched, and the next port will contain those changes. So change rules before the import, or port the effect in a commit of its own.

## Configuration and data

Changes to these files are decisions. Review them like code. The tests check that this table names every file.

| File | What it is | Who must review it |
| --- | --- | --- |
| `config/extension.json` | The extension's repository, the commits of the import, the known result, the patches the extension needs first, what must be gone from it first (each with the reason and what removes it), and whether a WooCommerce release has the built-in yet (this decides what a changelog entry looks like). | Whoever makes the import or the release. |
| `config/layout.json` | Which files come into core, where they go, and which files core removes, each with a reason. A note next to that last list says who decided what. A reason that starts with "OPEN QUESTION" stops the import, and so does any row of `open`, the places that are not settled yet. | An engineer who knows the built-in. |
| `config/names.json` | The lists behind the naming rules. | Everyone who reviews names. |
| `config/rewriter.json` | Namespaces and constants, the folders and methods of the extension's class for scripts, styles and images, and where core has its templates and its version. | An engineer who knows the extension's start-up. |
| `config/exceptions.json` | Lines of the extension that a person has judged, each with the reason. | An engineer who knows the extension. |
| `data/name-table.json` | The new name of each class at the import. | Core and WooPayments engineers together. |
| `data/name-table-history-rows.json` | Names of classes that existed at the import base and were gone when the main table was made. | The same people; quick, because these classes are gone later. |
| `data/name-table-pr-*.json` | Names of classes that a port added, proposed by the rules. | The reviewers of that port. |
| `data/pull-numbers.json` | Which of the extension's numbers are pull requests, read from GitHub. | Nobody line by line; it only decides between `/pull/` and `/issues/` in links. The messages stay in core for good, so each link names the right kind. |
| `data/reference-exceptions.json` | Texts in old messages that look like a reference and are not, each with its reason. | A quick read. |
| `prerequisites/container-class-names.patch` | A change the extension needs first: its container must find a service under every name of its class. This is the product code of the extension's own change. **If that change is edited before it is merged, make this file again** from the merged commit, with `git diff`. Leave it here until after the import. | WooPayments engineers, as a pull request in the extension. |
| `templates/OldNames.php.template` | The generated class with the map of old names. It ships with WooCommerce. | Core engineers. |
| `templates/register-old-names.php.template` | The generated file that turns the map on. It ships with WooCommerce. | Core engineers. |

## Dependencies

[`nikic/php-parser`](https://github.com/nikic/PHP-Parser) is the only one at run time, and `composer.lock` pins it. It finds things in the code; the tool then edits the original text, so formatting stays.
