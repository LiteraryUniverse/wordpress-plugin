# Literary Universe for WordPress

Add **Literary Universe latest posts** or **Literary Universe featured post**
in the WordPress block editor. Both blocks inherit the theme and link back
to Literary Universe (LU). No account, token or theme edit is needed.

This is a development preview. Live results require the LU public blog feed
from [the upstream change](https://github.com/StorytellerCZ/Literary-Universe/pull/1484)
to be deployed. This plugin is not published in the WordPress directory.

## Install

1. Use WordPress 6.5 or later with PHP 8.0 or later.
2. Run `make package` from the plugin repository with GNU gettext and zip installed.
3. In **Plugins → Add Plugin → Upload Plugin**, upload `literary-universe.zip` and activate it.
4. Insert either block in a post or page. Set the blog ID and, optionally,
   an LU story language such as `cs` or `pt-BR`. Use the page preview to see the result.

The latest block shows three posts by default and supports 1–25.
The featured block takes a post ID. It disappears when that post is removed,
restricted or leaves the latest 25 unrestricted posts. The plugin never
substitutes another post. English and Czech labels are included.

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
The request contains the blog ID and optional language. No reader credentials
or post bodies are needed. The plugin shares responses within one request and
stores only block settings in the post. Exclude these pages from full-page
caching so removed content disappears on the next request. An unavailable
feed renders nothing.

## Test

Run `./tests/run.sh` with Node.js 24+ and npm. It downloads WordPress Playground,
activates the plugin in a temporary WordPress installation and renders both
blocks against intercepted feed requests. No LU data is fetched.
