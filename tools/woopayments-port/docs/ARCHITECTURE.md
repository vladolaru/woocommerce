# Architecture

## The stages

A command that works on a port is a row of stages. Each stage is one class with one public method, `run()`. It takes the results of the stages before it and returns its own: a small object that cannot change. A command class names its stages in order, and nothing else decides what happens next.

```text
 port                                              verify
 ----                                              ------
 Port\Check     what goes where                    Verify\Read     which commit is the port of what
     |                                                 |
     v                                                 v
 Convert        the extension before the change, and after it, in core's shape
     |          (one class, used by both)              |
     v                                                 v
 Port\Apply     git cherry-pick                    Verify\Compare  each file: the extension's, merged, or to read
     |                                                 |
     v                                                 v
 Port\Report    what a person must do              Verify\Report   what to read, and what was not checked
```

- **A result carries exactly what is printed**: a status, one headline, and details only where a person must act, or where a stage ends the command. The same facts, as data, are what `--json` gives. `Progress` turns the results into text and JSON, and no other class does.
- **A stage that cannot go on throws `Stopped`**, with the reason and what to do. `Progress` prints it as the line of that stage, and the command ends with exit code 3.
- **Nothing is kept between two runs.** Every run converts again. The text for the pull request is written once and never read back.

## How a change gets into core

1. `Convert` converts two commits of the extension: the one before the change on its main line, and the change itself. A pull request that was merged with a merge commit is one change too. Any other commit stands for its branch, and the commit before the change is then the one where the branch left the main line (`Extension::branch_start()`, for `port` and `verify`).
2. The converted files are written into core's repository as git objects, with plumbing commands and a temporary index (`Git\Objects`). A file that no rule changes, such as an image, is copied when core does not have it. So a commit in core never points to something that only the extension's clone has.
3. `Port\Apply` writes two commits that no branch has: the files before the change, without a parent, and the files after it on top. The difference between the two is the extension's change in core's shape.
4. `git cherry-pick` of the second one does what it does for any commit. Its exit status says how it went. When files collide, git's own commands finish or abort it.

`Verify\Compare` looks at one path at a time and needs four files: the converted one before and after the change, core's in the parent of the commit, and the one in the commit. `git merge-file` merges the first three. Whatever is not explained by that is for a person to read, so an unknown case can only make the list longer.

## How one commit is converted

```text
  ExtensionTree   which files come in, parsed
        |
        +--> RenameMap   old name -> new name   <-- NameTable
        +--> Placement   old path -> new path   <-- Layout
        |
        v
  Rewriter        for each file: rules -> edits -> new text
        |
        v
  Converter       the changed files are written, the others are taken as they are
```

- **Edits, not printing.** The parser only finds positions. The rules answer with "replace these bytes by this text". Everything else stays as it was, byte for byte.
- **Rules do not see each other.** Each rule reads the original source. If two rules want to change the same text, the run stops. One overlap is allowed: a change inside text that another rule deletes, or replaces with what a person wrote for core, is dropped.
- **Unknown code stops the run.** The rules know exact lists of cases. Everything else goes to `UnclearCode`, which stops with all places at once. There is no "probably".
- **The whole extension is the input.** A name or path in one file depends on other files, so a commit is always converted as a whole.
- **Nothing refers to a hole.** `MissingNames` compares what the carried files use with what they declare. A name of our own that no carried file declares stops the run, whatever the reason: core removes its file, its folder stays out, or the extension deleted it.
- **The extension's main file is read and not carried.** `ExtensionHeaderFile` writes the values of its header into a class. `Convert` shows a person each change to the rest of it. `declared_by_the_start` in `config/rewriter.json` has what carried code expects from it.
- **What core leaves out is not converted.** `ExtensionTree` keeps the classes of these files apart, so they get no name, no alias and no place of their own. The rule `LeftOutClasses` takes their uses from the code around them, line by line as `config/exceptions.json` says.

## Ideas to know

- **One class runs git.** `Git\Git` runs only the commands that the owner of a repository lists: `Git\Core` for your core checkout, and `Git\Extension` for your clone of the extension, where all of them only read. A caller says which exit statuses are an answer. Any other stops the tool with git's own message, so a failure is never taken for a "no".
- **One answer to "is there anything for core in this change".** `Change::is_for_core()` decides it for `port` and for `list`.
- **Trailers are the only record.** `WooPayments-Commit`, `WooPayments-Since`, `WooPayments-PR`, `WooPayments-Import` and `WooPayments-Tool` in core's commit messages say where a commit comes from. There is no state file in core.
- **Data files have one form.** `Schema` knows every key. An unknown one stops the tool, because a check that reads a mistyped key would pass without a word.

## The folders

Each class says in its first comment what its one job is. Start with the one in the last column.

| Folder in `src/` | What it does | Start with |
| --- | --- | --- |
| `Stages` | The stages of `port` and `verify`, and their results. | `Convert`, `Progress` |
| `Rewrite` | Turns the extension at one commit into core's files. | `Rewriter`, then `Context` |
| `Rewrite/Rules` | One class for each rule, described in [RULES.md](RULES.md). | `Rule` |
| `Scripts` | Asks the TypeScript parser of core's workspace for the translation calls in scripts. | `ScriptParser` |
| `Names` | Reads the reviewed names, and proposes names for new classes and tests. | `NameTable` |
| `Messages` | Makes references in commit messages harmless, and checks the result with patterns of its own. | `ReferenceRewriter` |
| `Import` | The import and its check, with a private work folder for its thousands of results. It goes away afterwards, and nothing else uses it. | `ImportPlanner` |
| `Git` | The only code that runs git, the two clones, and the trailers. | `Git`, then `Core` |
| `Cli` | One class for each command. | `Application` |
| `src/` itself | `Toolkit` builds the parts from the settings. `Converter` converts one commit. The rest is shared: JSON, writing files, exit codes. | `Toolkit` |

Of the rules, only `TextDomains` changes scripts, and only `StylesheetAddresses` changes stylesheets. `OtherFiles` lists the other paths in both that break.

## What is deliberately not here

- **No check of the whole repository against the extension.** Core will change this code on purpose. `verify` checks one commit.
- **No rewriting of scripts and stylesheets,** except the text domain. One path in the real import breaks. A list is enough for that.
- **No record of core's own changes.** Git has them.
- **No fetching.** You know best when your clones are up to date. The tool says how new the extension's is.
- **No branches, no `--continue`, no undo.** Git has commands for these, and everyone knows them.
- **No search for moved files in `verify`.** Two paths on the list are easier to trust than a guess.
- **No check of the rest of a pull request.** GitHub shows its commits, and a person reviews them.
- **No proof that the tool in your checkout is the reviewed one.** A changed tool agrees with itself. Check from trunk.
- **No guessing about changelog entries,** such as whether the text suits merchants. The tool copies or stays silent; people decide.
- **No Prettier.** Its output changes with its version and settings, and a port must be the same everywhere. Nobody reformats core's copy either: later ports would collide with the changed lines.
- **No list of exceptions that match nothing any more.** Such a row does nothing: it holds for one line of one file, and that line is gone.
- **No pushing, no pull requests, no bot.**
- **No framework.** Each command is a class with one method that does the work.
