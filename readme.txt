=== Crawlbright – SEO & AI Search Self-Check ===
Contributors: tjrtmonline
Tags: seo, llms.txt, schema, robots.txt, ai search
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check how well search engines and AI assistants can find, read and understand your site, then switch on safe fixes one by one.

== Description ==

Crawlbright looks at your site the way a crawler does and gives you a plain-language report with a score from 0 to 100. Every item says what was found, why it matters and what to do. Where Crawlbright can fix something itself, there is a one-click button that turns on a small, optional module.

It is free. There is no paid version, no ads, no account, no tracking and no "pro" upsell.

= What it checks (about 45 checks in 6 groups) =

**Crawling and indexing:** homepage loads, "Discourage search engines" setting, HTTPS, readable permalinks, robots.txt loads and does not block the site, sitemap listed in robots.txt, working XML sitemap, no noindex on the homepage, canonical links on the homepage and posts, missing pages return a real 404, attachment pages.

**On-page basics:** theme title support, homepage title length, tagline, meta descriptions on the homepage and posts, a single H1, image alt text in the Media Library and on pages, page language, site icon.

**Social sharing:** Open Graph tags and X (Twitter) cards.

**Structured data:** valid JSON-LD, Organization or Person, WebSite, Article data on posts.

**AI search and agents:** llms.txt, AI search crawlers (OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, PerplexityBot, Perplexity-User and others) allowed in robots.txt, AI training crawlers (GPTBot, ClaudeBot, Google-Extended, Applebot-Extended, CCBot and others) listed, firewalls or security plugins refusing AI crawlers, Content-Signal preferences, snippets allowed, Markdown versions of posts, REST API, feed discovery.

**Speed and mobile:** server response time, HTML size, compression, render-blocking scripts, image dimensions, lazy loading, mobile viewport and mixed content.

= Optional fix modules (all off until you switch them on) =

* Meta descriptions, with a custom field on every post and page
* Canonical links for the homepage and archives
* Open Graph and X (Twitter) cards
* Structured data: WebSite, Organization or Person, BlogPosting or WebPage, BreadcrumbList
* XML sitemap (the one built into WordPress, without the user list)
* robots.txt rules for AI crawlers, Content-Signal line and Sitemap line
* llms.txt generated from your pages and posts
* Markdown versions of posts and pages for AI agents
* Search engine verification tags (Google, Bing, Yandex, Pinterest)
* Thin page clean-up (attachment pages redirect to the file; noindex on date archives and, on single-author sites, author archives)
* Fallback image alt text from image titles
* Feed discovery links

= Works alongside SEO plugins =

When Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, Slim SEO or Squirrly SEO is active, Crawlbright still runs every check but pauses its own meta, canonical, social, schema, sitemap, verification and thin-page output, so nothing is printed twice. The AI-focused modules (robots.txt AI rules, llms.txt, Markdown versions, fallback alt, feed links) keep working.

= Privacy =

Crawlbright does not contact any outside service. The check sends requests only to your own site (homepage, one post, robots.txt, sitemap, llms.txt, REST API and a made-up URL to test 404 handling). Sitemap addresses listed in robots.txt are fetched only when they are on this site; addresses on other hosts are reported and skipped. Some of those requests use the user agent of an AI crawler to see whether your security setup refuses them. No data leaves your server and nothing is stored apart from the last report and your settings.

= What the checks are based on =

Google Search Central documentation, the Robots Exclusion Protocol (RFC 9309), the sitemaps.org protocol, schema.org, the Open Graph protocol, X cards, the llms.txt proposal (llmstxt.org), Content Signals (contentsignals.org), crawler documentation published by the AI companies, and Core Web Vitals guidance.

== External services ==

Crawlbright does not connect to any third-party or external service. It does not send data off your site.

When you run a site check, the plugin makes HTTP requests only to your own WordPress site (the same host as the Site URL / Home URL): the homepage, one sample post, robots.txt, your sitemap (only if it is on this site), llms.txt, the REST API, a made-up URL used to test 404 responses, and the homepage again with AI crawler user agents to see whether a local firewall blocks them. Redirects that leave your site are not followed. No personal data is sent, and nothing is transmitted to the plugin author or any other server.

== Installation ==


1. Install and activate the plugin.
2. Open **Crawlbright** in the admin menu and click **Check my site**.
3. Read the report. Click **Fix: turn on …** next to any item you want Crawlbright to handle.
4. Fine-tune descriptions, structured data, AI crawler policy and llms.txt under **Fixes and settings**.

Developers can also run `wp crawlbright scan` and `wp crawlbright module enable <id>` with WP-CLI.

== Frequently Asked Questions ==

= Will this get me into ChatGPT, Google AI Overviews or Perplexity answers? =

No tool can promise that. Crawlbright makes sure nothing technical stands in the way: crawlers are allowed in, they can find your pages and they can read and understand them. Useful, clearly written content still matters most.

= Does it change my theme or files? =

No. Modules add output while they are on and stop the moment you switch them off. robots.txt and llms.txt are generated on the fly. If your server has a real robots.txt or llms.txt file, that file wins and Crawlbright tells you to edit it instead.

= Should I block AI training crawlers? =

It is your choice. Blocking training crawlers (GPTBot, ClaudeBot, Google-Extended and similar) does not stop AI search crawlers from finding and citing you. Blocking all AI crawlers means you will not appear in AI answers.

= Some checks fail but the fix is on. Why? =

A page cache may still serve the old page. Clear the cache and run the check again. A firewall or CDN in front of the site can also behave differently from the check, which runs from your own server.

= Is there a paid version? =

No, and there will not be one.

== Screenshots ==

1. The site check with score and plain-language suggestions.
2. Fix modules and settings.

== Changelog ==

= 0.1.1 =
* Site checks only request URLs on this site and do not follow off-site redirects.
* Sitemap checks use the WordPress sitemap index URL, which works with or without pretty permalinks.
* robots.txt sitemap addresses on other hosts are reported and not fetched.
* Documented in an External services section that the plugin only talks to the site itself.

= 0.1.0 =
* First release.
