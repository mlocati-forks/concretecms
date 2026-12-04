# The API of this Concrete CMS site

The site calls itself "%siteName%" and runs on Concrete CMS %concreteVersion%.
Its REST API answers at %apiBaseUrl%

Which endpoints there are, what they take and what they answer is in the OpenAPI specification of this
installation, which `GET %openApiSpecificationUrl%` serves to a token that has the `system:openapi:read`
scope.
This guide only says what that specification can't say.

## Answers

A failure comes back with a 4xx status and `{"error": true, "errors": ["What went wrong"]}`, which the
specification doesn't describe.
Calling an endpoint that your token has no scope for is one of those failures, and it answers 400 as a
malformed request would: when a 400 says that the endpoint is out of scope, the request is fine and the
token isn't, and only the administrators of this site can widen the scopes of a client.

The `includes` query parameter asks for the objects related to the ones being read, and the specification
lists the values that each endpoint takes: `GET /pages/123?includes=areas,custom_attributes` answers with
the areas and the attributes of that page as well.
Attributes are read that way, while they are written as an `attributes` object keyed by attribute handle.

A list that takes an `after` parameter is walked with a cursor: pass as `after` the `meta.cursor.next`
of the answer you got, until no object comes back.

## Pages are made of versions

A page keeps every version of its contents: a visitor is served the approved one, while a user who may
edit that page is served the most recent one, draft and all.
Reads of this API serve the approved one, which is what a visitor sees: the `version` of a page answer
tells which one you are looking at.
A read of a single page takes `?version=recent`, which serves the most recent one instead, draft and
all, and only to whoever may see the versions of that page.

Editing a page that has no draft yet opens one: the change lands in a new, unapproved version, and the
site keeps serving the previous one until that version is approved, so what you have just written
comes back only with `?version=recent`.
Further changes keep landing in that same draft, so a client that edits and then approves publishes all
of them at once.
Approving is what publishes, so a draft nobody approves waits out of sight however long, and whoever
approves it in the end publishes what anybody else had left in it.

## Adding a page

Adding a page takes the handle of a page type and the handle of a page template: `GET /page_types` lists
the types, each with the templates it allows, and `GET /page_templates` names every template.

The page that comes out is an exception to the versions above: its first version is approved as it is
created, so the page is public right away, empty.

## Deleting a page

Deleting a page doesn't wipe it: unless the administrators of this site turned the trash off, the page
goes there, out of sight but still around.
Where a workflow guards the deletion, the answer only means that the request was filed.
The home page of a site is never deleted, and the answer says it was all the same.

## The site is a tree of pages

A site is a tree: one home page at the top, and every other page hanging under another one.
`GET /pages/{pageID}/children` walks one step down, and a page is added under the parent the request
names, which settles where it sits and what its address becomes.
A site that speaks several languages hangs the pages of every other language under a home page of its
own, so that their addresses begin with the path of that language (`/it/about/us`), and keeps each
language apart all the same: the home page of a language is not a child of the home page of the site, it
is where the pages of that language begin.
So `GET /pages` answers with the pages of the default language alone, the ones under the home page that
answers at the site root, and the other languages are walked from their own home page: `GET /sites` gives
the locales of a site, each with the `path` its pages begin with and the `home_page_id` to start from.
The `locale` of a page answer names the language it belongs to.

## An installation of several sites

This installation can hold several sites, each with a tree of pages of its own: `GET /sites` lists the
ones a request may read and says which of them is the default one.
What belongs to a single site is answered for one site at a time, and that goes for the boards and their
instances and for the calendars.
Which site that is follows the domain the request came to, so the same request sent to two domains of
this installation answers with the things of two different sites, and a request that came to a domain
this installation knows no site of is answered for the default one.
The `site` parameter names a site instead, by the `id` that `GET /sites` gives, which is the way to ask
for one site while calling the domain of another.
What belongs to no site in particular belongs to every one of them and comes whatever that parameter
says: its `site_id` is `null`.

The pages are answered for one site at a time as well, and naming one answers with its pages the way
calling its own domain does: the ones of its default language, the others being walked from the home
page of each.
Elsewhere that parameter only narrows what comes, and nothing is left out without it: a stack hands over
the versions made for the languages of one site alone, and the entries of an Express entity that keeps
them apart by site are the ones of that site.

## The address of a page

A page is served at its `path`, appended to the site root: a page whose `path` is `/about/us` answers at
%siteRootUrl%about/us
Take that root as it is, instead of building one out of the host: it already carries whatever this
installation puts before the path of a page, such as the `index.php/` that it needs while it isn't
rewriting its URLs.
Nothing answers at an address such as `/pages/123`: that is an endpoint of this API, not an address of
this site.
The home page is the one without a path of its own, `null`, and it answers at the site root itself.
The last step of that path is the `url_slug` of the page, which a client can choose when it adds or
updates one: left out, it is made out of the name of the page.

A page that has never been published is a different matter: its `path` is `/!drafts/` followed by its own
ID, so it answers at %siteRootUrl%!drafts/123, and only to a user who may see the versions of that page.
To anybody else the site answers 404, as it does for a page that isn't active.

## Areas and blocks

A page holds areas, an area holds blocks, and the blocks are the contents of the page.
Some block types hold areas of their own, so the chain goes on: the columns of a `core_area_layout`
block are areas, and they hold blocks like any other.
A `core_container` block shows a container, a piece of layout that brings areas of its own, and those
areas hold blocks just the same: `GET /containers` lists the containers, and every theme of
`GET /page_themes` carries the ones it can show.
The areas of a page answer carry the ones that live inside blocks too, under the handle that nests them
(`Main : 7 : Column 2`), and an inner area nothing renders any more keeps its blocks in the version: the
page stops showing them, which is what the web interface calls orphaned blocks.
Which areas a page has is up to the theme it is shown with: the theme declares them and names them, and
that name is the handle an area is identified by.
The `theme` of a page answer names the theme it is shown with: the one of the page, when it carries one,
and the one of its site otherwise, which `GET /sites` gives as `defaults.page_theme`.
A client can give a page a theme of its own, and `GET /page_themes` lists the ones of this installation,
each with the grid framework its layouts are sized on.
A theme can come in skins, which are the same pages in other colours: the `theme_skin` of a page names
the one it is shown with, and stays empty where the theme offers none.
Sending it empty hands the page back to the skin of its site, and giving a page a theme that hasn't the
skin the page carries drops that skin instead of failing.
An area handle is a plain name and not a slug, capitals and spaces included, so it travels URL-encoded in
the path of a request (`Page%20Footer`), and the names themselves are a convention rather than a rule:
themes usually call `Main` the area that holds the body of a page, and `Page Header`, `Page Footer` and
`Sidebar` the other usual ones.
The areas of a page are records that whatever drew it created, so a page that nothing has drawn yet has
none, and a page whose theme or template changed still carries the areas the old one made:
`POST /pages/123/areas/refresh` draws the page, so that the areas it has are the ones its template
makes, and answers 204 with nothing: the areas are then read as always, with
`GET /pages/123?includes=areas`.
Make that call after adding a page, after changing the theme or the template of one, and whenever a page
comes back with no areas at all, which is what a page added earlier and never drawn looks like.
A container brings areas of its own, which the `areas` of its value name: that is where the blocks of a
container go.
A page hands over every area it has, the empty ones included; `GET /pages/123?includes=areas&areas=with_blocks`
asks for the areas holding a block instead.
Adding a block to an area handle that the page has never used creates that area anyway: the block is
saved, but a theme that declares no such area never shows it.

The fields of the `value` of a block depend on its block type, and `GET /block_types` answers with the
block types to work with, without the schema of their value: `GET /block_types/{handle}` adds the
`value_schema` of the value the blocks of that one take and give back, since the schemas of every block
type of an installation together are far larger than the one schema a client needs to compose a block.
A block type that declares no schema of its own is marked `x-concrete-undescribed`, and the only way to
learn its fields is to read a block of that type; a `value_schema` of `null` is an installation that has
kept a block type whose code it no longer holds, and nothing can be said about the value of its blocks.
An area can also hand back a block whose type the list leaves out, one the core writes for itself: there is
no value a client composes for it, and `GET /block_types/{handle}` answers 404 for its handle.
Each block type also carries the `custom_templates` its blocks can be shown with, the name of each and the themes
that give it: an empty `only_for_themes` is a template every page can be shown with, whatever its theme,
and the others only hold for a page shown with one of the themes they name. Two themes naming a template
alike are one entry, since what names a template is its name and not the file behind it.
None of them is needed: a block that names no template is shown with the default view of its block type,
and for most block types the list is empty.
A block carries the one it is shown with in its `custom_template`, empty for the default view, and takes
it beside its `value` when it is added or updated: the handle of one of the `custom_templates` of its
type, or an empty string to go back to the default view. A request that leaves it as it found it is asked
nothing, so a client can send back what it read even on a page whose theme has changed since.
An area and a block also carry the `custom_style` they are given beyond what the theme of the page does,
and a request that sends back the one it read asks for nothing, as with the custom template.
`PUT /pages/123/Main` writes the custom style of an area, which is the only thing of an area written that
way, since its blocks are added, updated, sorted and deleted one by one.
The custom style of a global area lives in the stack behind it, which is where the area of the page reads
it from and where a write puts it: it lands in a version of that stack tied to the version of the page, so
approving the page publishes it as well.
A field of a value that names something of the site carries the ID of it, and the `x-concrete-reference`
of the field says which kind of thing it names: `page`, `file`, `file-set`, `calendar-event` and so on.
`GET /system/references` lists the kinds this installation knows, each with the endpoint handing those
things over and the sentence that the description of such a field carries, which also tells when they
travel as something else than a plain ID. Leave alone the kinds you don't know, since new ones come
along with the core.
The endpoints they name are the dictionaries of this API: `GET /calendars` and
`GET /calendars/{calendarID}/events`, `GET /file_sets`, `GET /file_folders`, `GET /topic_trees`,
`GET /thumbnail_types`, `GET /page_feeds`, `GET /boards` with the instances of each, and
`GET /express_entities`. Read them to offer a choice instead of asking for an ID.
A field holding rich text takes HTML, and the links in it name a page or a file of this site instead of
carrying its address: `{CCM:CID_123}` for the page whose ID is 123, `{CCM:FID_<file>}` for a file and
`{CCM:FID_DL_<file>}` to have it downloaded, `{CCM:BASE_URL}` for the root of the site, and
`<concrete-picture fID="<file>" />` to show an image, where a file is named by UUID as it is everywhere
else here.
The site turns them into addresses while it draws the page, so write them instead of the address you read
in a browser: a page that is renamed or moved keeps whatever points at it by ID, while an address written
by hand stops working.
The description of such a field lists the tokens it takes.

To lay blocks side by side, add a block of the `core_area_layout` type: it holds columns of its own, and
the value it gives back names the area of each of them, for the areas endpoints to fill.
The area that holds the layout is none the wiser, and keeps holding its other blocks as before.
A layout can also be made out of a ready-made one, and `GET /layout_presets` lists them: the ones whose
`theme` is empty were defined in this installation and fit any page, while the others only fit the pages
shown with the theme they name.

## Attributes

Some of the objects this API serves carry attributes, and which ones they carry is up to this
installation, since whoever builds a site adds the attributes it needs: a client asks for them instead
of knowing them.
`GET /attribute_categories` answers with the kinds of object that carry attributes: pages, files and
users among them, and the entries of an Express entity, one kind per entity, because the attributes of
an entry belong to its own entity alone. Each of them says in words what it holds, and the handle it
goes by is what the next endpoint takes.
`GET /attribute_categories/{categoryHandle}/keys` answers with the attributes available for one of those
kinds, each with the handle a value is written under and the type that settles what the value looks
like.
Some types say more about their attributes: a select names the options to pick from and whether more
than one of them goes, a topics attribute the tree its topics come from, an Express one the entity of
its entries. The kind of object may add something of its own as well, as an object named after it: the
attributes of the users say where the site asks for them and where it shows them.
`GET /attribute_types` lists the types an attribute can be of, where each of them is available, and the
name of the schema that describes the attributes of that type, which is how a client reads those extra
fields without knowing them beforehand. Leave alone the fields you don't know, since a package of this
site brings the types it wants.
A type whose values are more than a plain string also names the schema of a value, so that what comes
back can be read without guessing: a duration carries the number and the unit it counts in, while an
attribute that names something of the site, a page or a file, carries it wrapped in a data property, the
way an include does.
What comes inside that wrapper is up to the token, here as everywhere else a thing of the site travels
inside something else: the whole thing where the token carries the scope of the endpoint serving the
things of that kind and the account behind it is allowed to read that very thing, and its id alone where
either is missing. So a token reading the pages and nothing else reads of a user named by an attribute
the ID it takes to write it back, and nothing more; the same goes for the author of an entry, for the
files of a page and for the groups of a user. Ask for the scope of what you mean to read, and the
specification of each endpoint says which one that is, as well as the permission it asks about.
What you write instead is in the specification, among the `attributes` of the model being written, and it
is often shorter than what you read: a date goes as text, a select as the IDs of its options, an Express
attribute as the UUID of an entry, and an attribute that names a user as the ID of that user, which a
read hands over whole.
A write wants the ID of the thing a value names, and takes as that ID any object carrying one, the
wrapper a read puts around it included: so an attribute read from an object can be written again,
changed or not, without being taken apart first. A file is the exception every endpoint of this API
makes, here too: it travels by UUID, and the HTML of a rich text value names the files it refers to
by UUID as well, the way the content of a block does.
Which thing a value names is in the `reference` of the key, the same kind that a field of the value of
a block carries in its `x-concrete-reference`, and it is empty for a key holding something of its own. The attributes of an object are not written back the
way they are read, though: a read hands them over as a list, each naming the key it belongs to, while
a write takes an object whose properties are those keys.

## Stacks

A stack is a set of blocks that a page shows wherever a `core_stack_display` block puts it, and
`GET /stacks` lists the ones of this installation.
A stack answers with the ID of the page that holds its blocks: the areas endpoints work on that page,
in its `Main` area, so filling a stack is filling an area like any other.
A stack of a site that speaks several languages answers with a version of itself per language, under
`localized`, each the page of its own blocks.
The `id` of the stack is still the one to hand to a `core_stack_display` block whatever the language of
the page it sits in: the site shows the version of the language that page speaks, and the stack itself
where that language has none.
The blocks of a stack and of its localized versions travel with `?include_contents=true`, where the
request is allowed to read them.

## Global areas

A global area is an area showing the same blocks on every page that draws it, as the header and the
footer of a theme usually are, and `GET /global_areas` lists the ones of this installation.
Its blocks are kept in a page of their own, as the ones of a stack are, and not in the pages drawing it:
a global area answers with the ID of that page, and the areas endpoints work on it, in its `Main` area.
Its `name` is the handle the area has in the pages drawing it.
It answers with a version of itself per language under `localized`, and with its blocks where
`?include_contents=true` asks for them, the way a stack does.
A global area comes into being the first time a page draws it: one that a theme declares and that no
page has shown yet is not listed.

## The cache

A site that caches its pages keeps showing them as they were after a change made somewhere else: a page
drawing a stack or a global area is not told that their blocks changed, and a page listing other pages
is not told that one was added.
`DELETE /system/cache` clears the cache of this installation the way the Clear Cache page of the
dashboard does. It takes a user who may open that page, so a token of the client credentials flow, which
carries no user, is refused.
It leaves alone what the dashboard may delete along with the cache, unless asked: `?thumbnails=true`
deletes the thumbnails of the files as well, and `?empty_global_areas=true` the global areas that never
held a block, which may be the ones about to be filled.
Every page is drawn again afterwards, which is heavy on a busy site: call it once, at the end of a set
of changes, and only where those changes show in pages other than the ones changed.

## Files

The identifier of a file is its UUID, whatever the specification calls that parameter: a numeric ID
answers only for the files added before UUIDs existed, which have none.

## This installation

These are the sites served by this installation, each with the root that the paths of its pages are
appended to:

%sites%

`GET /sites` tells more about each of them, and above all the locales it is written in: a locale says
the path its pages hang from, `/` for the default one and something like `/it` for the others, so the
language of a page is the locale whose path the path of the page begins with.
