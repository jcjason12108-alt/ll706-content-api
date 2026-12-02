=== List All Pages/Post ===
Contributors: Jason Cox
Tags: rest api, posts, pages, json, n8n, rag
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Clean WordPress REST API endpoints for listing published posts and pages in JSON for n8n/RAG ingestion workflows.

== Description ==

List All Pages/Post adds custom REST API endpoints under `/wp-json/ll706/v1/` for content ingestion. Public feeds exclude password-protected content. Draft, private, pending, future, and `any` status requests require a logged-in user with permission to edit that content type, and each returned item is checked individually.

No Composer dependencies are required.

The plugin includes a settings page at Settings > List All Pages/Post. The settings page lets administrators configure default API values, open endpoint links, and optionally restrict access.

For Firecrawl, use the HTML start URLs shown on the settings page:

* `/ll706-firecrawl/posts/`
* `/ll706-firecrawl/pages/`

These pages list normal crawlable links to published content only.

By default, JSON endpoints include cleaned content for both posts and pages. You can disable that default in settings or override each request with `include_content=false`.

== Endpoints ==

* `/wp-json/ll706/v1/posts`
* `/wp-json/ll706/v1/pages`
* `/wp-json/ll706/v1/posts/summary`
* `/wp-json/ll706/v1/pages/summary`
* `/ll706-firecrawl/posts/`
* `/ll706-firecrawl/pages/`

== Query Parameters ==

Posts and pages:

* `include_content=true|false`
* `limit=number` default `500`, maximum `2000`
* `status=publish|draft|pending|private|future|any`
* `modified_after=YYYY-MM-DD`
* `author=ID`
* `orderby=date|modified|title|id`
* `order=asc|desc`

Posts only:

* `category=slug`
* `tag=slug`

== Response Fields ==

Each item includes:

* `id`
* `type`
* `title`
* `slug`
* `url`
* `normalized_url`
* `excerpt`
* `content` when `include_content=true`
* `date`
* `modified`
* `status`
* `author_id`
* `content_hash`

Posts also include `categories` and `tags`.

Pages also include `parent_id` and `menu_order`.

== Shortcodes ==

The plugin includes simple endpoint-link shortcodes:

* `[ll706_posts_endpoint]`
* `[ll706_pages_endpoint]`
* `[ll706_content_api_endpoint type="posts" summary="false" label="Posts JSON"]`
* `[ll706_content_api_endpoint type="pages" summary="true" label="Pages Summary"]`

== Installation ==

1. Upload the `ll706-content-api` folder to `/wp-content/plugins/`.
2. Activate "List All Pages/Post" in WordPress.
3. Visit `/wp-json/ll706/v1/posts/summary` or `/wp-json/ll706/v1/pages/summary`.
4. Optional: configure defaults at Settings > List All Pages/Post.

== GitHub Updates ==

Automatic updates are powered by Plugin Update Checker and use packaged ZIP assets from published GitHub releases at https://github.com/jcjason12108-alt/ll706-content-api/releases. The repository is public, so the plugin does not use a GitHub token.

== Security ==

Password-protected posts and pages are excluded from JSON, summary, and Firecrawl feeds. Requests for anything other than `status=publish` require an authenticated user with permission to edit that content type. Each non-published item must also pass a per-item read permission check.

Administrators can also enable "Restrict links" in Settings > List All Pages/Post. When enabled, published JSON endpoints, summary endpoints, and Firecrawl start URLs require a logged-in user with permission to edit the requested content type.

== Changelog ==

= 1.0.7 =
* Excluded password-protected content from public JSON and Firecrawl feeds and summary counts.
* Added per-item permission checks for non-published content.
* Switched automatic updates to verified GitHub release ZIP assets and updated Plugin Update Checker to 6.0.
* Corrected the internal version used for option migrations.

= 1.0.6 =
* Updated plugin compatibility metadata and confirmed WordPress 7.0 compatibility without behavior changes.

= 1.0.5 =
* Enabled branch-only GitHub update checks to avoid release endpoint errors when using main-branch updates.
* Updated the plugin URI to the GitHub repository.
* Added support for the generic `PLUGIN_UPDATE_GITHUB_TOKEN` token constant and environment variable.

= 1.0.4 =
* Added GitHub update support with Plugin Update Checker.
* Added optional private repository token support.
* Updated WordPress compatibility metadata.

= 1.0.3 =
* Content is included by default for both posts and pages.
* Added a Restrict links setting for JSON API and Firecrawl URLs.
* Settings page JSON links now explicitly include content.

= 1.0.2 =
* Added Firecrawl-friendly HTML start URLs for posts and pages.
* Added Firecrawl links to the settings page.

= 1.0.1 =
* Added Settings > List All Pages/Post admin page with direct endpoint links.
* Added configurable defaults for limit, include content, order by, and order.

= 1.0.0 =
* Initial release.
