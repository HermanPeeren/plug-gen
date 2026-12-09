# Developing Plug-gen

How Plug-gen is put together, how to work on it, and how it is released. What
the component is *for* is in the [README](../README.md).

## Layers

Paths below are relative to `ADMIN`, which is
`src/administrator/components/com_pluggen`.

| Layer                                                   | Where | Depends on Joomla |
|---------------------------------------------------------|---|---|
| Metamodel: what a plugin *can* be                       | `ADMIN/src/Generator/Metamodel`, `ADMIN/src/Types/*/form.xml` | no |
| Model: one concrete plugin description (the saved JSON) | `ADMIN/src/Generator/Model` | no |
| Generators: pure `model → file set`                     | `ADMIN/src/Generator/Generators` | no |
| Component: forms, storage, download                     | `ADMIN/src/{Controller,Model,View,Table}` | yes |

The generator core deliberately contains **no Joomla imports at all**, so it can be unit
tested without bootstrapping the CMS. `tests/Unit/NoJoomlaDependencyTest.php` enforces that.

Generators never touch the filesystem. They write into an in-memory `FileCollection`;
a separate writer turns that into a ZIP. This is what makes the whole core testable.

### The engine is not this component's

`FileCollection`, `ZipWriter`, `ProtectedRegionMerger`, the three emitters, the
renderer, `Pipeline`, `GeneratorInterface` and `ValidationException` were all
written here, and none of them live here any more. They are
[`yepr/generator-core`](https://github.com/HermanPeeren/generator-core), shared
with Exten-gen, Meta-gen and Gen-gen, under `Yepr\Gen\Core`.

That was always the plan - the library was extracted from this component at
stage 0 of the family's rework plan - and this component went on running its own
copy until 4.1. The two turned out not to have drifted: swapping them changed
the golden output by nothing at all. `tests/Unit/SharedEngineTest.php` is what
keeps it that way, and its first rule is the important one. A copy does not come
back by somebody deciding to fork the library; it comes back by somebody adding
`Generator/Output/FileCollection.php` because that is where it used to be, and
every test still passing because the class they wrote does what the library's
does.

What stayed is what is about plugins: the metamodel, the model, the four
generators, the type bundles. What arrived is `Generator/Target/PluginTarget.php`
- which generators run, in what order, and what a model must satisfy first. The
library's `Pipeline` takes a model and a target, where the private one took a
model and knew the rest; naming the target is what the difference buys.

`PluginTypeGenerator` is the one bridge. A target's generator list is fixed and
which plugin type runs is a property of the model, so the dispatch lives in a
generator of its own - and `PluginTypeInterface` keeps the signature it always
had, so nothing a type author writes had to learn about the shared library.

**"Target" now means two things here.** A model carries a `target` saying which
Joomla it is generated *for*, which is what the section below is about. A
`TargetInterface` is the library's sense: the kind of artefact produced. Plugins
for Joomla 5 and 6 come out of the same one.

## Layout

`src/` mirrors the folder layout of a Joomla installation, so every file sits at
the path it will occupy on the site. The manifest's `folder=` attributes then
name real directories rather than translating between two layouts, and a new
part of the component - site code, media - is a folder in the obvious place
rather than a decision.

```
src/                                            the installable component
  pluggen.xml                                   manifest
  administrator/components/com_pluggen/
    src/Generator/                              what is about plugins; the engine is the library's
    src/Types/<Type>/                           one self-contained bundle per plugin type
    src/{Controller,Model,View,Table,Extension}/
    forms/ language/ services/ sql/ tmpl/
  components/com_pluggen/                       site code, when there is any
  media/com_pluggen/                            css, js and joomla.asset.json
tests/                                          unit tests + golden fixtures
cypress/                                        end-to-end specs
build/build.php                                 assembles the installable zip
```

The site folder is not there yet; the manifest carries the block it will need as
a comment. The build script copies whatever is under `src/`, so adding it is a
matter of writing files and uncommenting.

## Plugin types and plugin groups

The form asks for the plugin type once. There is no separate "group" field: a
Joomla plugin group and a generator type map one to one today, and two fields
that must agree are only a way for them to disagree. The stored model still
records `plugin.group`, derived from the chosen type, so a generator reading the
JSON never has to resolve a type to learn where the plugin belongs.

They are not the same idea, though, and the metamodel keeps them apart. A group
is a deployment fact: a folder under `plugins/`, what
`PluginHelper::importPlugin('finder')` loads. A type is one template set. The
`content` group alone holds an event bridge (`plg_content_finder`), a display
plugin (`plg_content_vote`) and a referential-integrity plugin
(`plg_content_joomla`); offering those as separate starting points would be three
types in one group. `PluginTypeAndGroupTest` pins the one-to-one assumption and
fails the day it stops holding, pointing at the form that then needs a second
choice.

The dropdown lists **every** plugin group. Groups without a type bundle are shown
disabled rather than hidden, so it is visible what the generator cannot write
yet. Disabling is a browser hint only: `BlueprintModel::save()` refuses an
unavailable type as well.

## The edit form

Four tabs, whatever is installed:

| Tab | Holds |
|---|---|
| General | Everything shared by all plugin types, plus the injected services |
| Plugin Parameters | The parameters the generated plugin offers its own users |
| Type Settings | One `config_<type>` block per plugin type |
| Custom Code | One `slots_<type>` block per plugin type |

The last two hold every type at once. Each type's block is a single
non-repeating `subform` field carrying `showon="plugin_type:<id>"`, so the
browser shows the one belonging to the selected type and hides the rest. The
alternative - a tab per type - is two tabs per plugin type, which is fine at
four types and unreadable at twelve.

A non-repeating subform posts its children as `config_finder[context]`, exactly
the grouping `<fields name="config_finder">` produced before, so `ModelMapper`
did not change. What did change is the rendered ids, which gain a second
underscore: `jform_config_finder__context`. The Cypress specs select on those.

### What the form asks for, and what it works out

The form asks for the plugin's **name**, written the way anyone would write it:
`Article Update Notification`. Everything the code needs is derived from it,
each in the shape that consumer wants:

| | |
|---|---|
| `className()` | `ArticleUpdateNotification` - also the namespace segment, and the finder adapter's `$context` |
| `elementName()` | `articleupdatenotification` - the folder under `plugins/<group>/`, the `element` column, the tail of the language key |
| the name itself | the readable half of `PLG_FINDER_... = "Finder - Article Update Notification"` |

The conversion keeps letters and digits, capitalises each word and drops
everything else, so `article update notification`, `Article-Update-Notification`
and `Article Update Notification` are the same plugin. Capitals already inside a
word survive, so `HTML cleaner` gives `HTMLCleaner` and not `HtmlCleaner`.
What is validated is the *result*: a name has to yield a legal PHP identifier.

This is also why nothing in the model can name a path any more. The element is
letters and digits by construction, so there is no spelling of a name that
escapes the output directory - what used to be a rule enforced on a field the
user typed is now a property of the derivation, and a Cypress spec says so.

The whole namespace follows as well (`rootNamespace()`:
`Acme\Plugin\Finder\ArticleUpdateNotification`, group studly-cased as Joomla
does it), so the form asks only for the organisation. A field the user can set
is a field they can set wrong, and a plugin whose namespace disagrees with its
group does not autoload - a failure with no message attached.

The same reasoning removed the finder type's `context` field. It is the string
Smart Search matches in `pluginDisable()`, and the type's own validation
required it to equal the element apart from capitals - so it could never be
anything but the class name, and it is now derived rather than asked for.

Note that most fixtures cannot show any of this: they are called `Recipes` or
`Time`, one word, where the three forms differ only in capitals.
`fields-recipe-extras` is the exception (`RecipeExtras`, `recipeextras`), and
`ModelFormatTest` carries the rest of the multi-word cases.

### Field descriptions

Every field on the blueprint form carries a description, which is useful the
first few times and clutter after that. A toolbar button shows and hides them,
and the state it starts in is a component option - on by default, because the
descriptions are the documentation.

Joomla core has the same button, and this does not use it. Core's
`ToolbarHelper::inlinehelp()` toggles a class that `layouts/joomla/form/`
`renderfield.php` puts on each description, and only when the form's XML carries
`<config><inlinehelp button="show"/></config>`. A subform builds a child Form
from the `<form>` element inside the field, which has no `<config>` of its own,
so the class never reaches a subform's children - and on this form the type
settings and the custom code are subforms. Core's button would toggle the
descriptions on the General tab and leave the rest alone.

What is toggled instead is one class on the `<form>`, with a CSS rule matching
`div[id$="-desc"]` - the id Joomla gives every description container, subform or
not. The starting state is rendered server-side, so the page never shows
descriptions the user asked not to see and then removes them once a script runs.
`media/com_pluggen/js/descriptions.js` flips that class and, as core does, keeps
`aria-describedby` in step: a control should not claim to be described by
something that is not on screen. Both halves have a Cypress spec, one of them
asserting on a field inside a subform, which is the case that motivated all of
this.

### The generated package

The archive a blueprint generates is named `plg_<group>_<element>-<version>.zip`
- `plg_finder_articleupdatenotification-1.0.0.zip` - from `packageName()` on the
model. The version is in the name for the same reason it is in Plug-gen's own
releases: a downloads folder full of identically named archives says nothing
about which is which, and the one that matters is usually not the newest by
timestamp.

The controller strips the name again before it becomes a path and a download
header, even though the model it came from has just passed validation. The
version puts dots in a file name, so any run of them is collapsed to one: no
stripped remainder can spell a parent directory.

### Injected services

Beside the fixed list of stock services, a blueprint can declare any number of
its own: a name, an expression that builds the value, and an optional import.
Each becomes one setter call in the generated provider, `name` capitalised into
`set<Name>()`. The expression is written out as typed - the same contract as the
custom code in a slot - while the name and the import are checked before
generation starts, because a malformed one produces a provider that does not
parse and the user meets that as a white page on their own site.

## The stored format

The model JSON carries `modelVersion`. It is at **1.1**, which replaced `plugin.element`, `plugin.namespace` and
`plugin.className` with `plugin.name` and `plugin.orgNamespace`. Reading a 1.0
model, the class name is the one of the three that still carries the word
boundaries, so it is split back into a name: `ArticleUpdateNotification` becomes
`Article Update Notification`, which derives all three again identically.

`PluginModel::fromArray()` reads a 1.0 model and upgrades it on the way in, so a
blueprint saved before the change still opens; the upgraded model is written
back in the new shape the next time it is saved. A version this code does not
know is left as it is, so `ModelValidator` refuses it rather than misreading it.
`ModelFormatTest` pins all of that, including that the values 1.0 stored
explicitly come back identical from the derivation.

The blueprint table's `title` column became `name` at the same time, through
`sql/updates/mysql/0.4.2.sql`.

## Targets

The blueprint asks which Joomla version the output is for, and that choice
changes exactly one thing: how `services/provider.php` registers the plugin.

A Joomla 6 plugin is registered through `Container::lazy()`, which wraps the
factory in a lazy proxy, so the plugin object is only constructed when an event
it listens for is actually dispatched rather than on every request that imports
its group. `lazy()` arrived with joomla/di 3.1, which Joomla ships from 5.4
onwards, and core plugins adopted it in 6.1.

A Joomla 5 plugin gets the plain closure core used before that. This is not a
matter of taste: Joomla 5.0 to 5.3 carry joomla/di 3.0, where the method does
not exist, so `lazy()` there is a fatal "Call to undefined method" the first
time the plugin boots - and it boots during `importPlugin()`, which means the
whole page, not just the feature. `TargetTest` pins both variants.

Everything else is the same for both lines, which is worth stating because it
is easy to assume otherwise. The manifest does not differ: `php_minimum` and
`targetplatform` are update-server elements, not install-manifest ones, and
Joomla ignores them in an extension manifest. The generated plugin classes use
no syntax newer than PHP 8.1. `SubscriberInterface` and the service provider
work the same way in both.

One gap: each type declares a `targets` list in its `type.json`, and nothing
reads it. A type that could not support Joomla 5 has no way to say so yet.

## Adding a plugin type

Drop a folder in `ADMIN/src/Types/<Name>/`:

```
Definition.php        implements PluginTypeInterface
type.json             id, label, plugin group, targets
form.xml              the type-specific fieldset (fields carry showon="plugin_type:<id>")
templates/*.tpl       the files this type generates
```

Nothing else has to change: `TypeRegistry` discovers it, its group stops being
greyed out in the dropdown, the edit form picks up the fieldset, and the pipeline
asks the definition which generators to run.

Four bundles ship: `Task`, `Workflow`, `Finder` and `Fields`. A new one wants a
fixture model in `tests/Fixtures/models/` with its golden output (run
`php tools/generate-fixture.php <name>`), a `<Type>TypeTest`, and, when its
form has repeatable subforms, a case in `TypeFormRoundTripTest`.

A type that has settings of its own for the manifest's `<config>` also
implements `Generator/Metamodel/ManifestConfigInterface`. The fields type is the
one that does: core declares every field parameter twice, per field in
`params/<type>.xml` and once more in the manifest as the plugin-wide default an
empty field setting falls back to, so its field parameters are written into
`<config>` beside the ones from the Plugin Parameters tab.

### The fields type

A fields plugin is wired by files rather than code: `FieldsPlugin` registers a
field type for every `tmpl/<type>.php`, loads `params/<type>.xml` into the
field's edit form, and builds the form field from a `<field>` node whose `type`
is the field type's name and whose attributes are the plugin's parameters
merged with the field's own. A field type named after an existing form field
(`time`, `color`) therefore gets an empty plugin class; `fields-time` is that
case. Code is generated only where the convention runs out:

- another form field than the type's name: `onCustomFieldsPrepareDom()` sets
  `type` on the node, as core's media plugin does with `accessiblemedia`;
- a form field of the plugin's own (`own`): a skeleton `src/Field/<Type>Field.php`
  and `addfieldprefix` on the node. Refused for the name of a core form field,
  because `Form` puts the prefix in front of Joomla's own namespace for the rest
  of the request and the plugin's class would replace Joomla's everywhere;
- list types and other types in one plugin: one class cannot have two parents,
  so it extends `FieldsListPlugin` and sends the other types to
  `FieldsPlugin::onCustomFieldsPrepareDom()` directly, past the options and
  `validate="options"` the list base adds. `fields-recipe-extras` covers this
  and the two cases above.

The language key a type is listed under is the one
`FieldsPlugin::onCustomFieldsGetTypes()` asks for: `PLG_FIELDS_<ELEMENT>_LABEL`
when the type is named like the plugin, `PLG_FIELDS_<ELEMENT>_<TYPE>_LABEL`
otherwise.

## Development

```
composer install          # phpunit, phpstan, phpcs, php-cs-fixer
composer test             # unit tests
composer analyse          # phpstan, level 5
composer cs               # phpcs, see phpcs.xml.dist
composer cs-fix-dry       # php-cs-fixer, dry run with a diff
php build/build.php       # -> build/com_pluggen.zip
```

`composer install` is not optional any more. The generation engine is
`yepr/generator-core`, so the classes under test refer to a library only
composer puts on disk - which is what retired `tests/run.php`, a runner written
for a machine that had none. There is no longer a suite for such a machine to
run, and the shim in `tests/TestCase.php` that went with it is gone too.

The package a site installs carries the library under `library/`, and
`src/script.php` installs it when the site has none or an older one. Joomla has
no way for a manifest to declare a dependency on a library, so every extension
in this family that needs one ships it; the version bundled is read out of
`script.php`, so the build cannot produce a package whose own install script
refuses the library inside it.

```
php build/build.php                     the newest local build, else the release
php build/build.php --library=one.zip   that one
php build/build.php --no-library        none, for a site that already has it
```

### Joomla as reference material

Static analysis needs the Joomla classes Plug-gen extends. Unpack a Joomla
package into `/joomla` (git-ignored, listed under `scanDirectories` in
`phpstan.neon`):

```bash
# Newest stable full package of the Joomla 6 line
url=$(curl -s 'https://api.github.com/repos/joomla/joomla-cms/releases?per_page=50' \
  | grep -o 'https://github.com/joomla/joomla-cms/releases/download/6\.[0-9.]*/Joomla_6\.[0-9.]*-Stable-Full_Package\.zip' \
  | head -1)
curl -L -o joomla.zip "$url"
unzip -q joomla.zip -d joomla && rm joomla.zip
```

There is no static "latest" URL to point at: `downloads.joomla.org/latest` is an
HTML page rather than a file, and the version-shaped paths on that host all need
the exact version number. The releases API is the machine-readable answer.

Note the `6\.` in that pattern. It pins the **major line**, not merely the newest
release, and that matters: Joomla tags 5.x and 6.x in the same repository and
ships them on the same days - 5.4.8 and 6.1.3 were both published on 18 August
2026 - so GitHub's own `/releases/latest`, which is no more than the most
recently tagged non-prerelease, hands back a 5.x patch as soon as one lands after
a 6.x one. That would quietly fill `/joomla` with the wrong major version and
have PHPStan check this component against it. Change the `6` when the component
targets a newer line.

Joomla's own update stream is the wrong tool here: it serves `Update_Package`
archives, for upgrading a site rather than installing one, and as of 6.1.3
`update.joomla.org/core/list.xml` carries no 6.x entries at all.

Use the **full package**, not a git clone: the framework packages
(`Joomla\Database`, `Joomla\DI`, `Joomla\Event`) live in `libraries/vendor`,
which the repository does not carry.

One trap worth knowing: do not give PHPStan a `bootstrapFiles` entry that
registers an autoloader. Once an autoloader is present PHPStan resolves classes
through it instead of through the scanned files, and every Joomla base class
turns into "class not found" even though `/joomla` is scanned.

### Releasing

The version lives in one place: `<version>` in `src/pluggen.xml`. The build reads
it, names the package after it, and the release workflow refuses a tag that
disagrees with it.

1. Edit `<version>` in `src/pluggen.xml` (and `package.json`, which is cosmetic
   but easier to keep in step than to explain later).
2. Run `php build/update-xml.php`, which rewrites `updates.xml` and the version
   in `media/com_pluggen/joomla.asset.json` from the manifest.
3. Commit both.
4. Create the tag `v<version>` and push it with the tag included. In PhpStorm:
   **Git > New Tag...**, then **Git > Push...** with *Push Tags* ticked.

Pushing the tag runs `.github/workflows/release.yml`, which checks the tag
against the manifest, runs the unit suite, builds `com_pluggen-<version>.zip`
and publishes it as a GitHub release with generated notes. Nothing is uploaded
by hand.

To build locally without releasing: `composer build`, or run `build/build.php`
from the Composer tool window in PhpStorm.

### The update server

The media asset manifest carries the version Joomla appends to every asset URL,
so a stale one serves a cached stylesheet after an upgrade. It is written by the
same script as `updates.xml` and checked by the same workflow step.

An installed site learns about a new version from `updates.xml` in the root of
this repository, served raw by GitHub and pointed at by `<updateservers>` in the
manifest. It names the release asset by URL, so it has to be regenerated for
every version - step 2 above. Forgetting either hides the release from every
installed site or offers a download that 404s, and nothing else in the build
would notice, so the release workflow regenerates the file and fails when the
committed one differs.

Once the release is published, the workflow writes the download's SHA-512 into
`updates.xml` with `php build/update-xml.php --checksum` and commits that to
`main` itself. Joomla checks a downloaded update against it and warns when
there is none. It has to come from the workflow because a zip built on another
machine has different timestamps and line endings, so its hash does not match.
Pull `main` after a release, before the next version bump. Without `--checksum`
the script keeps a committed checksum while the download stays the same, and
drops it when the version changes.

`targetplatform` is a regular expression anchored at the start of the Joomla
version. It reads `6\.[0-9]+`, which offers the update on any Joomla 6 and on
nothing older: Plug-gen is written against Joomla 6, whatever version a
*generated plugin* targets. `client` is omitted because Joomla defaults it to
the administrator application, which is where a component belongs.

## Security

Generation writes arbitrary PHP. Plug-gen therefore:

- never writes into `plugins/`; output is a ZIP, installed through Joomla's installer;
- requires the dedicated `core.generate` action, which is Super User equivalent;
- never `eval()`s or includes user-supplied code;
- validates every model value that reaches a path, and rejects traversal;
- routes all output through emitters that escape per target language.
