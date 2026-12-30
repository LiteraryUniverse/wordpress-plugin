# Literary Universe for WordPress

Display public Literary Universe (LU) content with five server-rendered
blocks. The public blocks need only a blog ID. A separate, optional admin
screen lets trusted creators work on LU posts from this site.

| Block | What it shows |
| --- | --- |
| Latest posts | 1–25 recent public summaries, default 3 |
| Featured post | A public post by ID, even after it leaves the first page |
| Blog archive | Pages of 25 summaries with publication dates, tags, public bylines and available LU covers |
| Blog community | Links to available sections such as Q&A, mailing list, forum and events, plus published pages |
| Fan club | The active club introduction, tier names and highlights, with links to join or access member benefits |

This development preview needs the [extended LU feed](https://github.com/StorytellerCZ/Literary-Universe/blob/develop/docs/api/blog-feed.md)
for community, archive and older featured posts. The package is unreleased.
With an older LU deployment, the community and fan club blocks stay empty
and post selection is limited to the first page. Pricing, sign-in, membership,
payments and member-only reading happen on LU.

## Install

1. Use WordPress 6.5 or later with PHP 8.0 or later.
2. Run `make package` from the plugin repository with GNU gettext and zip installed.
3. In **Plugins → Add Plugin → Upload Plugin**, upload `literary-universe.zip` and activate it.
4. Insert a block in a post or page. Set the blog ID and, optionally,
   an LU story language such as `cs` or `pt-BR`. Use the page preview to see the result.

The latest block shows three posts by default and supports 1–25.
The featured block takes a post ID. It disappears when that post is removed,
restricted or unpublished. The plugin never
substitutes another post. English and Czech labels are included.

## Optional creator access

In `wp-config.php`, before WordPress loads, read the blog ID and token from
your server environment.

```php
define( 'LU_BLOG_ID', getenv( 'LU_BLOG_ID' ) );
define( 'LU_BLOG_TOKEN', getenv( 'LU_BLOG_TOKEN' ) );
```

Open **Tools → Literary Universe**. The admin screen and private REST route
require both settings. Only users with `manage_options` can use them.
WordPress cookie requests use the REST nonce through `wp.apiFetch`.

Use a dedicated LU credential with `blog:read`, `blog:write` and posting
permission. Every authorized site administrator can read drafts and publish
as that credential on the single configured blog. Use this only on sites
where all such administrators are trusted. Never cache the admin route.

Choose **New post** to save an unpublished draft. Edit the original title,
slug, introduction, Markdown, tags and AI disclosure. Changes to live posts
take effect on save. Publish separately, schedule in your browser's local
time, or return a post to draft. A version conflict leaves your changes in
the form. Copy them before reopening. Check LU before retrying a request
whose outcome is uncertain.

New drafts have no membership gate. Set fan club restrictions on LU before
publishing member content. Existing restrictions are preserved. Use LU for
translations, cover uploads, podcasts, rich widgets, tier management and
any body the [author API](https://github.com/StorytellerCZ/Literary-Universe/blob/develop/docs/api/blog-authoring.md)
cannot safely edit in Markdown.

## Find IDs

For a personal blog at `/blog/ink/`, replace `ink` below with its slug.
Use the returned `_id` as the blog ID.

```sh
curl -sS https://literaryuniverse.com/graphql -H 'Content-Type: application/json' \
  --data '{"query":"{ blog(type: \"user\", slug: \"ink\") { _id } }"}'
```

For a featured post, open
`https://literaryuniverse.com/api/blogs/BLOG_ID/feed.json` with that ID.
Find the title in `items` and copy its `id`.

## Data and caching

Adding a block makes the WordPress server request the public feed from
[literaryuniverse.com](https://literaryuniverse.com/) when rendering the page.
The request contains the blog ID, optional language and block selection. No reader credentials
or post bodies are needed. The plugin shares responses within one request and
stores only block settings in the post. Exclude these pages from full-page
caching so removed content disappears on the next request. An unavailable
feed renders nothing.

## Test

Run `./tests/run.sh` with Node.js 24+ and npm. It downloads WordPress Playground,
activates the plugin in a temporary WordPress installation and renders all five
blocks and exercises the admin route against intercepted requests. No LU data is fetched.
