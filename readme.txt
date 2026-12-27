=== LLMs.txt Lite ===
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Serves /llms.txt and Markdown copies of your pages for AI agents.

== Setup ==
1. Plugins > Add New > Upload Plugin, choose the zip, activate.
2. Settings > LLMs.txt Lite to choose content types and options.
3. Visit yoursite.com/llms.txt and yoursite.com/some-page.md

== Good to know ==
* Google Search ignores llms.txt. This helps AI agents, not Google rankings.
* A real llms.txt file on the server takes priority over the plugin.
* If llms.txt gives a server 404, make sure your server passes .txt and .md requests to WordPress.
* A CDN or page cache that answers before WordPress runs can stop agent redirects.
* In a subfolder install, the address is yoursite.com/folder/llms.txt

== Developer filters ==
llmsl_is_allowed, llmsl_html, llmsl_markdown, llmsl_index, llmsl_wants_markdown
