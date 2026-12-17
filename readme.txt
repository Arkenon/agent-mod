=== AgentMod – AI Agent, Chatbot & MCP Server for WordPress ===
Contributors: arkenon
Tags: ai, mcp, chatbot, claude, ai agent
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, Cursor or any MCP app to WordPress, or chat with an AI agent in wp-admin. Drafts for review, and you decide what AI may do.

== Description ==

AgentMod lets AI work on your WordPress site. Ask in plain words, and it does the work:

* "Write a blog post about our summer sale and save it as a draft."
* "Find every page that mentions our old phone number and show me where."
* "Install a contact form plugin and activate it."
* "Which plugins have updates waiting?"
* "Create a hero section pattern with a heading, text and a button."
* "Change the site's time zone to Europe/Istanbul."

[youtube https://www.youtube.com/watch?v=zTKy_T0Ilak]

= Two ways to use it =

**1. From the AI app you already use (MCP server)**
AgentMod turns your site into an MCP server. MCP (Model Context Protocol) is the open standard AI apps use to work with other software. Connect Claude Desktop, Claude Code, Cursor, VS Code or any other MCP client, and work on your site from there. Your AI app uses your existing subscription: no API key is needed in WordPress.

**2. From a chat panel inside wp-admin**
Open the AgentMod chat from the admin bar and talk to your site's AI agent. This uses your own AI provider API key (OpenAI, Anthropic, Google and others) through the WordPress AI Client and Connectors.

Both use the same AgentMod tools, and you can use both at once.

= You stay in control =

* **Access modes for AI apps.** *Read only*: AI apps can look but not change anything. *Drafts only* (the default): they write posts and pages as drafts for you to review, and can copy a live page into a draft to rework it; published content, plugins, themes, users and settings stay untouched. *Full access*: every tool your account may use.
* **Your permissions, never more.** AI apps sign in with a connection password for your account and can only do what your WordPress user is allowed to do. Revoke a connection with one click.
* **Asks before risky changes.** Tools that delete or overwrite data are marked as such, so AI apps ask you first. In the admin chat, every change waits for your approval in a confirmation dialog.
* **Built-in guards.** AgentMod refuses changes that would break your site: changing the site address, deactivating AgentMod itself, deleting the active theme, removing the last administrator or your own account. Passwords are never shown to the AI; WordPress sends its usual emails instead.
* **Activity log.** Every tool call from an AI app is logged with the time, user, tool and result.

= Get started in two minutes =

1. Install and activate AgentMod.
2. The setup wizard asks how you want to use it.
3. *MCP:* choose an access mode, create a connection password and paste the ready-made configuration into Claude, Cursor or VS Code.
4. *Admin chat:* connect an AI provider under Settings → Connectors, then click the AgentMod icon in the admin bar.

= What AI can do on your site =

AgentMod (free) includes more than 100 tools:

* **Content:** list, read, create and update posts, pages and custom post types; duplicate a page as a draft; trash, restore and delete; revisions with restore; find and replace text across many posts with a preview first.
* **Block editing:** read a page's block outline and insert, replace, move or delete single blocks without rewriting the whole page.
* **Media:** browse the media library, upload from a URL, fill in alt text and captions, set featured images, delete.
* **Comments:** list, reply, approve, unapprove, mark as spam, trash and delete. Commenter e-mail and IP addresses are never shown to the AI.
* **Design:** block templates and template parts, patterns, global styles (colors, fonts, spacing), navigation menus, classic menus and menu locations, widgets, Additional CSS and Customizer settings, with block markup validation.
* **Categories, tags and custom taxonomies,** with term custom fields.
* **Plugins and themes:** list, search the WordPress.org directory, install, activate, deactivate, update and delete.
* **Users:** list, create, edit profiles, roles and custom profile fields, send password resets and delete with content reassignment.
* **Settings and system:** read and update WordPress settings with validation; Site Health checks; the PHP error log; WordPress/PHP/MySQL versions, pending updates, scheduled events (run one now), cache and permalink flushes, including the page cache of WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround, WP-Optimize, Breeze, Cache Enabler, Hummingbird, Nginx Helper and Autoptimize.

= Works with your plugins =

When these plugins are active, AgentMod adds tools for them:

* **Native Custom Fields:** create and edit custom post types, taxonomies, options pages and the meta fields of posts, terms and users, with the plugin's own tools.
* **WooCommerce:** customers, coupons, product variations, product categories and attributes, stock updates for many products at once, refunds, sales reports and best sellers, store totals, shipping zones and tax rates, next to WooCommerce's own product and order tools.
* **Advanced Custom Fields:** read and fill in the custom field values of posts, pages, terms, users and options pages, with type checks.
* **Contact Form 7:** list, create and edit forms and their mail settings; read the messages Flamingo saved.
* **Redirection:** list, add, change and delete redirects; see the 404 errors visitors hit.
* **Yoast SEO, Rank Math, All in One SEO, SEOPress, Elementor, Fluent Forms, WPForms:** their own AI tools (WordPress Abilities) are offered to AI apps automatically.

Each plugin can be turned off for AI apps on the MCP Server page. Abilities that any other plugin registers are available to the admin chat, and you can pick which ones AI apps may use over MCP.

**Tool search mode:** with many plugins, an AI app can get three tools (search, run a read-only tool, run a tool) instead of hundreds and find the rest by searching. Useful for apps that limit the number of tools.

= Get Pro to unlock more =

* Full-screen AI Workspace: one distraction-free place for every AI feature.
* Multiple agents, each with its own role, personality and model, and an Agent Tray to switch between them.
* AgentMod Hub: import ready-made agents and skills.
* AI Skills: reusable instructions you attach to agents.
* Conversation history: save, search and restore past chats.
* Frontend widgets: AI contact forms, FAQ and floating chat panels for your visitors.
* Scheduled tasks: multi-step agent runs on a schedule.
* Code snippets and theme/plugin file editing, also available to AI apps over MCP.
* Import / export of settings and configuration.

= Requirements =

* WordPress 7.0 or higher (WordPress AI Client and Abilities API)
* PHP 7.4 or higher
* MCP server: Application Passwords, which WordPress turns on for sites served over HTTPS (and for local development sites)
* Admin chat: an AI provider plugin compatible with the WordPress AI Client, with an API key

== Frequently Asked Questions ==

= What is MCP? =

MCP (Model Context Protocol) is an open standard that lets AI apps use tools in other software. With AgentMod's MCP server, an AI app such as Claude can read and change your site using AgentMod's tools, within the access mode you choose.

= Do I need an API key? =

Not for MCP: your AI app (Claude, Cursor, VS Code…) uses your existing subscription. The admin chat needs an API key from an AI provider, because the AI runs from your WordPress site.

= Which AI apps can connect? =

Any MCP client that supports the Streamable HTTP transport with custom headers, including Claude Code, Cursor and VS Code. Claude Desktop connects through the official `@automattic/mcp-wordpress-remote` proxy. The MCP Server page shows a ready-to-paste configuration for each. Apps that only accept OAuth sign-in, such as ChatGPT connectors and claude.ai web connectors, are not supported yet.

= Can AI delete my content? =

Not in the default *Drafts only* mode: AI apps can read and write drafts, nothing more. In *Full access* mode they can use every tool your account may use; tools that delete or overwrite data are marked so your AI app asks you first. In the admin chat every change waits for your approval.

= Do I need the MCP Adapter plugin? =

No. AgentMod includes the official WordPress MCP Adapter. If you install the MCP Adapter plugin or another plugin that ships it, AgentMod uses that copy instead.

= Does the admin chat work with any AI provider? =

Yes. AgentMod uses the WordPress AI Client, so any provider plugin compatible with it works: OpenAI, Anthropic, Google and others.

= Is there a limit on how much content the AI reads? =

Yes, to keep requests fast and costs low. Searches return at most 20 items per call and full content is read for at most 5 posts at once. Both limits can be changed under AgentMod → Settings.

= Where can I see which tools are available? =

AgentMod → MCP Server lists the tools available to AI apps in the current access mode, and lets you turn plugin integrations off or switch to tool search mode. AgentMod → Abilities lists every ability registered on your site.

= For developers =

AgentMod is built on the WordPress Abilities API and AI Client. Its MCP server is registered with the MCP Adapter at `/wp-json/agent-mod/mcp`. Filters include `agent_mod_mcp_abilities` (the tools exposed over MCP; other plugins' abilities can also be picked on the MCP Server page), `agent_mod_mcp_drafts_abilities`, `agent_mod_mcp_categories` and `agent_mod_mcp_required_capability`, plus prompt and ability execution hooks for the admin chat. Abilities may declare `annotations.readonly`, `annotations.destructive` and an `action_policy` (`direct`, `preview` or `forbidden`).

== Screenshots ==

1. MCP Server page: turn the server on, pick an access mode and connect Claude, Cursor or VS Code with a connection password.
2. The tools AI apps may use in the selected access mode, and tools from other plugins you can allow.
3. Activity log: every tool call made by a connected AI app. In drafts-only mode, changes to published content are refused.
4. Setup wizard: choose between connecting an AI app over MCP and chatting inside WordPress admin.
5. The admin chat: ask the AI agent to work on your site, in Ask, Plan or Execute mode.
6. Highlight the tools the agent should use for a message.
7. The AgentMod dashboard.

== Changelog ==
= 1.4.2 =
* Updated: Bundled Native Custom Fields library to 1.4.9. Rewrite rules are no longer rebuilt and saved to the database on every page load, only when a post type or taxonomy changes.

= 1.4.1 =
* New: Plugin integrations over MCP. While these plugins are active, AI apps get their tools automatically, each group can be turned off on the MCP Server page: Native Custom Fields, WooCommerce, Yoast SEO, Rank Math, All in One SEO, SEOPress, Advanced Custom Fields, Elementor, Fluent Forms, WPForms, Contact Form 7 and Redirection.
* New: 23 WooCommerce tools: customers, coupons, product variations, product categories and attributes, stock updates for many products at once, refunds, sales reports and best sellers, store totals, shipping zones and tax rates.
* New: Advanced Custom Fields tools: read and fill in the field values of posts, pages, terms, users and options pages.
* New: Contact Form 7 tools: list, create, edit and delete forms and their mail settings; read the messages Flamingo saved.
* New: Redirection tools: list, add, change and delete redirects; see the 404 errors visitors hit.
* New: Tool search mode for MCP. AI apps get three tools (search, run a read tool, run a write tool) instead of the full list, for apps that handle many tools poorly. Access modes apply the same way.
* Updated: Flush caches also clears the page cache of 12 cache plugins (WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache, WP Fastest Cache and others).
* Updated: Tool search ranks tools that match more words of the request higher and also looks at their input fields. This improves the admin chat too.

= 1.4.0 =
* New: MCP server. Connect Claude (Claude Code and Claude Desktop), Cursor, VS Code and other AI apps to your site at `/wp-json/agent-mod/mcp`. They use the AI subscription you already have, so no API key is needed in WordPress. The new AgentMod > MCP Server page creates a connection password with one click and shows a ready-to-copy setup for each app.
* New: Access modes for AI apps. Read only: they can look but not change anything. Drafts only (the default): they write posts and pages as drafts, can copy a live page into a draft to rework it, and cannot touch published content, plugins, themes, users or settings. Full access: every tool your account may use. Your own WordPress permissions always apply.
* New: MCP activity log: every tool call made by a connected AI app, with time, user, tool and result.
* New: Tools from other plugins: choose which abilities other plugins register (WooCommerce and others) AI apps may use over MCP.
* New: The MCP Adapter library is bundled. When the standalone MCP Adapter plugin is active, AgentMod uses it instead.
* New: 48 tools, more than 100 in total. Media library (browse, upload from a URL, alt text and captions, featured images, delete); comments (list, reply, approve, spam, trash, delete; commenter e-mail and IP are never shown to the AI); duplicate a post as a draft, trash, restore and delete; revisions with restore; block editing (read a page's block outline and insert, replace, move or delete a single block); classic menus and menu locations; widgets; Additional CSS and Customizer settings; Site Health, the PHP error log and running a scheduled event; term and user custom fields.
* New: The setup wizard asks how you want to use AgentMod: from an AI app over MCP, or from the admin chat with your own API key.
* Updated: New plugin name, description and Dashboard text that explain what AgentMod does in plain words.
* Updated: Tools that delete or overwrite data are marked as destructive, so AI apps ask you before using them.

= 1.3.10 =
* Updated: Tested up to WordPress 7.2.
* Fixed: On WordPress 7.2 the settings and agent screens built with Native Custom Fields did not show their fields ("Error initializing fields" in the console). The bundled Native Custom Fields library is updated to 1.4.8.
* Updated: The workarounds for the AI Provider for Anthropic connector are turned off, since the connector fixes them itself from version 1.0.6. Keep that plugin up to date.

= 1.3.9 =
* Fixed: The demo video on the plugin page was broken and has been replaced with a working one.

= 1.3.8 =
* Fixed: OpenAI-compatible gateways (custom base URLs, proxies, self-hosted gateways) that answer in streaming format (`data: {...}` lines ending with `data: [DONE]`) even when no stream was requested failed with a JSON parse error. Requests to a `/chat/completions` endpoint now ask for a non-streamed answer explicitly when the request does not say otherwise, and a streamed answer that arrives anyway is reassembled into a normal one: text, reasoning, tool calls, finish reason and token usage are kept, and a JSON answer followed by a trailing `data: [DONE]` is cut at that marker. Regular JSON answers and other providers are not touched.

= 1.3.7 =
* Added: Optional support for the Agents API (`wp_register_agent()`). When the Agents API is installed, agents that other plugins register there appear in the chat's Agent Tray and run on AgentMod: its tool loading, Ask/Plan/Execute modes and write confirmation apply to them exactly as to AgentMod's own agents, and AgentMod's base system prompt stays in front of the agent's own instructions. An agent only gets the abilities it declares. Nothing changes on sites without the Agents API.
* Added: Abilities can declare an `action_policy` (`direct`, `preview` or `forbidden`, the Agents API vocabulary). `preview` always asks for confirmation, even on an ability annotated read-only, and keeps it out of Ask and Plan modes; `forbidden` abilities are never offered to the agent. A declared policy can only make an ability stricter, never skip the confirmation.
* Fixed: The Agents API's own abilities (`agents/*`, e.g. `agents/chat` and `agents/ability-call`) are no longer offered to the agent or listed in the Ability Tray. `agents/ability-call` could run any other ability under its own name, past the write confirmation.
* Fixed: With "All Abilities", the Ability Tray could list abilities the agent never gets (the MCP Adapter's, the Agents API's and AgentMod's own system tools), and @-mentioning them emphasized nothing. The tray now lists exactly the abilities the agent can call.

= 1.3.6 =
* Fixed: In the chat, the Send button could end up below the visible area once the conversation and the prompt grew long, so it could only be reached by zooming the browser out. When the composer tools did not fit on one line, the Send button wrapped onto a line of its own; now only the tools wrap and Send/Stop always stays at the bottom right.
* Fixed: With a long prompt, the text cursor was shown several lines below the text being typed and only lined up again after resizing the input. As soon as the input showed a scrollbar, the text and the cursor wrapped at different widths; both now reserve the scrollbar's space.
* Improved: The message input grows with its content (in Chromium-based browsers) up to a maximum height and then scrolls, and it can no longer be resized beyond that height, so it never pushes the chat's actions off screen.
* Changed: The assistant turns passed to the `agent_mod_append_messages` action now include the `provider` and `model` the answer was generated with, so extensions that store conversations can restore the model a conversation last used.

= 1.3.5 =
* Fixed: With a Claude model, a longer task could stop with "Generation stopped due to token limit (4096) with stop reason "max_tokens"" and the whole run was lost. When no limit is set, the Anthropic connector caps every response at 4096 tokens, thinking included, which a single long tool call (a code snippet, block markup, a plan) can exceed. AgentMod now raises that cap to 16,000 tokens; the cap is a ceiling, so shorter answers cost the same. Claude 3 models keep their own lower limits, and a value set explicitly is left unchanged. The `agent_mod_anthropic_max_tokens` filter changes the value. OpenAI and Google models were not affected.

= 1.3.4 =
* Added: Dynamic tool loading, the new default. Instead of sending every ability with every request, the agent starts with a few tools and loads the abilities a task needs through the new `agent-mod/find-abilities` tool; what it finds stays available for the rest of the run, and tools used in the recent messages are loaded up front. On a site with about 100 abilities, the tool definitions sent with each request drop from about 23,000 to about 1,100 tokens, so even a "hello" costs a fraction of what it did. Write confirmation, auto-approval and the read-only rule of Ask and Plan modes work exactly as before. Agents with 15 or fewer abilities still get all of them up front. The new "Tool Loading" setting (Settings > Abilities) switches back to sending every ability.
* Changed: The "Ability Source" and "Allowed Abilities" settings are removed. The default agent can use every ability and finds the ones it needs; a selection saved in an earlier version is no longer applied.
* Changed: AgentMod's own chat tools (`ask-user`, `present-plan`, `request-approval`, `find-abilities`) moved to a separate "AgentMod — System" ability category. They are offered automatically where they apply and are no longer part of ability selections, where selecting or leaving them out never had an effect.
* Fixed: The MCP Adapter plugin's abilities (`discover-abilities`, `get-ability-info`, `execute-ability`) are no longer offered to the agent. `execute-ability` could run any other ability under its own name, so the confirmation dialog showed "execute-ability" instead of the actual action, and a session approval for it covered every ability.
* Added: `create-post` and `update-post` can assign taxonomy terms (categories, tags and custom taxonomies) with the new `terms` parameter, one item per taxonomy. Terms are given by ID, slug or name and replace the post's terms in that taxonomy; an empty list removes them, and `append: true` on `update-post` adds to the existing ones. Taxonomies left out keep their terms. Missing terms are never created on the fly: the call fails and points to `create-terms`. The taxonomy, the post type and the user's permission to assign terms are checked before anything is saved, and terms are set before a post is published so publish-time hooks see them. Previously the agent could create terms but had no way to attach them to a post.
* Improved: `get-post` returns the post's assigned terms, grouped by taxonomy, including the taxonomies that have none, so the agent can see what is assigned and which taxonomies it can use.
* Improved: Older tool results are compacted only when the conversation grows large. Before, everything except the last four tool results was cut to a short stub on every step, even in a short run, so the agent lost data it had just fetched (for example a post type's custom field configuration) and had to ask for it or fetch it again. Now nothing is compacted until the history reaches about 80,000 tokens; it is then reduced to about 40,000, and the six most recent results are always kept in full.
* Improved: Compaction keeps the already compacted part of the history unchanged until the next compaction, so the providers' prompt cache (OpenAI, Gemini) is reused across steps instead of being invalidated on every step.
* Improved: A compacted nested result, such as a field configuration (sections, fields, sub-fields), keeps its structure (names, types, labels, options) instead of only its first 200 characters. The same summary is passed on to the following messages.
* Improved: Native Custom Fields configuration reads (`get-post-meta-fields`, `get-term-meta-fields`, `get-user-meta-fields`, `get-options-page`) are never compacted, and are passed on to the following messages with a larger summary.
* Fixed: A read-only tool whose earlier result had been compacted could not be called again, because the repeat guard counted it as an identical call. The agent then had neither the data nor a way to get it back. Such a call now runs again.
* Fixed: With "Enable site context" on, the agent still called `get-site-info` and `get-environment-info` on every request to fetch values that were already in the site context. The site context now includes the PHP version and tells the agent to use these values directly, and the default system prompt no longer asks for a tool call when the answer is already in the site context or the conversation.

= 1.3.3 =
* Added: Bulk text replace in posts. `preview-bulk-replace` (read-only) shows, for up to 100 posts at once, how many matches each post has with a before / after snippet, without saving anything. `bulk-replace-content` then applies the same change on the server; changed posts get a revision when their post type supports revisions. Literal text or regular expressions, an optional limit per post (e.g. only the leading label), case-insensitive matching that handles the Turkish i / ı / İ / I, and by default only the visible text is changed, never block comments or attributes. A change that would alter the block structure skips that post. Previously a task such as "remove the 'Short bio:' label from these 12 posts" needed a get-post and an update-post per post, and ran into the full-content read limit and the tool-call limit.
* Improved: `list-posts` filters. `titles` finds many posts by title in one call (ignoring case, extra spaces and accents, with a "contains" fallback) and reports the titles that matched nothing. Also added: `include` / `exclude` IDs, `search_columns` (e.g. search titles only), `content_contains` / `content_not_contains`, `meta_query` with comparison operators (`!=`, `LIKE`, `IN`, `EXISTS`, `NOT EXISTS`, `>` …) and AND / OR, `tax_query`, `author`, `date_after` / `date_before`, `content_preview` (the start of each post's text, which does not count against the full-content read limit) and `fields: "ids"` for the smallest output.
* Fixed: In long runs the agent listed the same posts again and again. Older tool results are compacted to save context, and a post list lost its IDs after a few more tool calls; the same happened between messages ("continue"). List results now keep every ID and title when compacted.
* Fixed: A read-only tool called again with exactly the same arguments in one run now gets a notice to reuse the earlier result, and from the third identical call on it is not executed, so a looping agent no longer uses up the tool-call limit and the provider's token limit.
* Fixed: `list-posts` passed an unchecked `orderby` value to the query.

= 1.3.2 =
* Added: Navigation menu abilities. `list-navigations` lists the block theme's menus (wp_navigation) with their item count and the templates / template parts that show them (e.g. the footer). `get-navigation` returns a menu as a tree of items addressed by path. `update-navigation` edits the existing menu in place with add / update / remove / move operations (a link that gets children becomes a submenu), or replaces its markup; all operations are validated before anything is saved. Previously the agent could not reliably edit an existing menu and created a new one instead.
* Added: Approval request dialog in Execute mode with Manual approval. When the agent wants your go-ahead before acting (for example because it chose a different approach than you asked for, such as a code snippet instead of editing a plugin file, the scope grew, or a step cannot be undone), it calls its new request-approval tool. A dialog shows what it will do, with "Continue", "Request changes" (typed right in the dialog) and "Cancel"; closing the dialog counts as Cancel. On Continue the agent carries the action out in the same run, and write actions still pass through the usual confirmation dialog. The tool is not offered in Auto mode, in Ask or Plan mode, or in unattended runs.
* Fixed: In Manual approval mode the agent could end its turn by announcing an action ("I am preparing the snippet") without doing it or asking, which read as if the work was done. Execute mode now tells the agent never to end a turn by announcing work it has not performed, and in Manual mode to ask for the go-ahead with the approval dialog instead of in plain text.
* Improved: When get-post or update-post is called with the wrong post_type, the error now names the post's actual type. Navigation menus are pointed to the navigation abilities and templates to the template abilities, instead of every mismatch being sent to the template abilities.
* Fixed: The full-content read limit of get-post now counts distinct posts. Re-reading the same post (e.g. after its earlier result was compacted out of the history) no longer uses up the limit and locks the agent out of that post.
* Fixed: create-post, update-post, create-pattern, update-pattern, duplicate-pattern and add-or-update-template / add-or-update-template-part stripped backslashes from the saved content. Escaped characters in block attributes (e.g. `"` for a quote) were lost, and a backslash in an attribute value left invalid JSON behind, so the block lost its attributes in the editor. Backslashes in titles were stripped too.
* Improved: Error notices in the chat panel are shown right above the composer instead of at the top of the conversation, so a stopped run is noticed without scrolling up.
* Improved: The chat modal no longer shows a second scrollbar; it uses the full height available and only the conversation scrolls. On very short screens the modal still scrolls as a fallback so the composer stays reachable.
* Improved: The composer (presets, message field and toolbar) stays fixed at the bottom of the chat modal from the first open, as in the AI Workspace, instead of sitting right below the last message.
* Improved: The conversation scrollbar in the chat modal and the Pro AI Workspace is thinner and light gray.
* Fixed: Long answers typed in the question dialog or as "Request changes" in the approval dialog were cut off. The agent saw only the first 2000 characters while answering, and only about 500 characters of the answer in later messages (fewer with non-Latin characters such as Turkish letters). A long list pasted as an answer was therefore treated as a much shorter list. Answers are now kept in full for the rest of the conversation, even in long runs and in older turns. If an answer is still longer than the limit, the agent is told that it was cut off.
* Added: "Max Answer Length (characters)" setting under Settings > AI Limits. It sets the longest answer kept from the question and approval dialogs. Default: 20000.
* Improved: Tool results kept in the conversation history no longer store non-Latin characters as escape sequences. Text with accented letters (e.g. Turkish) now takes much less of the history space.
* Updated: NCF library (native-custom-fields) to v1.4.6
* Fixed: The "Details" buttons on the Abilities page were always blue. They now use the admin color scheme chosen in your profile, like the other primary buttons.

= 1.3.1 =
* Added: The agent can ask you questions in a dialog instead of in the chat. Single-choice questions use radio buttons, multiple-choice questions use checkboxes, every question can take your own answer in a text field, and the option the agent recommends is preselected. Submitting continues the agent's run where it stopped; "Skip" lets it continue with sensible defaults, which it names. Questions are only offered in the admin chat, never in unattended runs.
* Added: Plan review dialog. In Plan mode the agent hands over the finished plan with its new present-plan tool; the plan stays in the conversation and a dialog offers "Approve & Execute" (with a Manual or Auto approval choice), "Ask Agent to Review", "Request Changes" (typed right in the dialog) and "Close". Answers to general questions in Plan mode do not open it.
* Improved: Execute mode now tells the agent to carry the request out in the same turn instead of describing what it is about to do and stopping, and to call write tools directly, since their approval is handled by the confirmation dialog. It asks only when a missing detail would materially change the outcome.
* Improved: In Plan mode the agent settles open choices (which fields or options to include, names and slugs, scope) with you before writing the plan, even when the request left the choice to it.
* Improved: Ability descriptions no longer say "Requires user confirmation", which made agents ask for permission in chat before every write. The four irreversible deletions (plugin, theme, user, term) still ask for confirmation unless you explicitly requested that deletion.
* Improved: The default base system prompt asks before calling a tool only when that tool needs a detail you have not given and the agent cannot look up or reasonably default, instead of "before calling any tools". Sites that saved their own prompt keep it; update it under Settings to pick up the new wording.
* Improved: list-posts returns posts in any status (drafts included) and can filter by `post_status` and by a custom field (`meta_key`/`meta_value`).
* Improved: get-post also returns the post status and its custom fields; create-post and update-post can write custom fields, and update-post can change the status (e.g. publish a draft). In update-post every field except post_id is now optional, so fields left out stay unchanged.
* Removed: The `agent-mod/list-recent-posts` ability; use list-posts with orderby "date" and order "DESC".
* Fixed: Inline citation markers from provider web search (e.g. "citeturn1view1") no longer show up in answers.

= 1.3.0 =
* Added: Setup wizard. After activation (and from the "No provider" link in the chat) a full-screen wizard walks you through connecting an AI provider via WordPress Connectors, choosing the basic agent settings (role, goal, base system prompt, personality, RAG, web search, default model, preset prompts), previewing Pro features and browsing the abilities the agent can use. Every settings step can be skipped.
* Added: Dashboard reminder to finish the setup until it is completed or dismissed.
* Improved: The Abilities list component can now be embedded in other screens.

= 1.2.6 =
* Added: Approval mode picker in Execute mode. "Manual" (default) keeps the confirmation dialog for every write action; "Auto" runs every tool call without asking. The choice is kept in memory only, so a page reload always falls back to Manual.
* Improved: Live tool-call progress is now shown in a collapsible card with the running tool and a call counter in its header. Each call appears as a bordered row with its status (running/done) and a one-line argument preview, and long runs show only the latest calls until "Show earlier calls" is clicked.

= 1.2.5 =
* Fixed: Typo in readme.txt
* Updated: NCF library (native-custom-fields) to v1.4.1

= 1.2.4 =
* Added: Taxonomy Ability Service to create, update and delete taxonomies.

= 1.2.3 =
* Improved: Dashboard's "Go Pro" sidebar card and Free vs. Pro comparison table now list every Pro-exclusive feature (AgentMod Hub, Agent Tray, Additional Abilities, Scheduled Tasks included) with clearer, consistent wording.
* Changed: "Upgrade to Pro" links now point to https://agentmodwp.com/pro-features/ instead of the direct Freemius checkout link.
* Added: A limited-time discount banner on the Dashboard (coupon `WP50`, 50% off, valid through December 31, 2026, new customers only).
* Added: A screenshot of the Pro Full-Screen AI Workspace on the Dashboard, above the Free vs. Pro comparison table.
* Fixed: The "Go Pro" card heading used the wrong text domain and was never translatable under `agent-mod`.

= 1.2.2 =
* Fixed: Tool calling failed with a "400 Bad Request" on Anthropic and Google when any registered ability declared an input schema those providers do not accept — for example WooCommerce 11.x `product-create` / `product-update`. Because the full tool list travels with every request, one unsupported schema broke every message, including plain chat with no ability call involved.
* Added: Anthropic connector repair — a tool's top-level `oneOf` / `anyOf` / `allOf` is flattened into a single object schema. Branch properties are merged and their enums are unioned, so no option the schema offered is lost.
* Improved: Google connector repair — tool schemas are now normalized against the Gemini schema subset: keywords the API does not define (`additionalProperties` and friends) and unsupported `format` values are dropped, `allOf` is merged into its parent node, and union types collapse to a scalar type plus `nullable`.

= 1.2.1 =
* Added: Overview video embed in readme.txt

= 1.2.0 =
* Added: Missing "Tested up to: 7.1" tag in readme.txt

= 1.1.9 =
* Bumped WordPress tested-up-to version 7.1
* Update NCF library (native-custom-fields) to 1.3.7

= 1.1.8 =
* Add: New filters into AIClientAdapter 
    - agent_mod_before_ability_execution
    - agent_mod_after_ability_execution

= 1.1.7 =
* Update NCF library (native-custom-fields) to 1.3.6

= 1.1.6 =
* Removed: Unused input_schemas in AbilityRegistrarService
* Update NCF library (native-custom-fields) to 1.3.5

= 1.1.5 =
* New: In-loop history compaction to reduce token usage by eliding old tool results and removing old binary attachments.
* New: AI provider HTTP timeout manager to prevent "cURL error 28" on long generations.
* Enhancement: Tool result digests added to conversation history, preventing the AI from repeating identical tool calls.
* Enhancement: Improved Block Template and Template Part creation logic (assigns theme taxonomies and resolves area for template parts).

= 1.1.4 =
* Fixed: Global Styles Ability-> Schema validation error for color presets.
* Updated: Increased max attachment count from 5 to 15.
* Added: 'text/html' mime type to supported image formats.

= 1.1.3 =
* Fixed: Errors and warnings Plugin Check found (2 errors, 1 warning).

= 1.1.2 =
* Improved: Agent personality traits.

= 1.1.1 =
* Added: Post type parameter into get and list post or pages abilities.
* Added: Default agent model selection in AgentMod settings page.

= 1.1.0 =
* Added: Site Management abilities (new "AgentMod — Site Management" category, 24 abilities) covering plugins, themes, settings/options, system status, cron and users — the native equivalent of the WP-CLI management commands, with no shell access required.
* Added: Guards for site management operations — protected options, self-protection for AgentMod's own plugins, active/parent/default theme protection, last-administrator protection and privilege-escalation checks on user roles.
* Fixed: An approved write action is now matched by ability name *and* arguments before it is exempted from confirmation. Previously the model could return different arguments on the confirmation turn and have them executed without a second prompt.
* Fixed: Chat processing issues.
* Improved: Connector repair system reliability and accuracy.

= 1.0.9 =
Added: Web search capability. Agent can search the web for information and use it in responses.
Added: Stop Chat button into composer.

= 1.0.8 =
* Updated: Pro version url.

= 1.0.7 =
* Added: Pro version announcement into dashboard.
* Fixed: Page loading issue while fetching provider model lists.
* Added: Default preset prompts into plugin settings.

= 1.0.6 =
* Added: Agent tray selector with avatars in the chat toolbar (always visible; shows the settings-driven Default Agent, extensions can add more agents)
* Added: `agent_mod_agent_config_data` PHP filter — lets extensions resolve an agent's full configuration server-side before the AgentConfig DTO is built
* Added: `agent_mod.agents` JS filter — lets extensions adjust the agent tray list client-side
* Changed: Chat requests now send only request-level agent fields (id, mode, provider/model, emphasized abilities); agent configuration is always resolved server-side

= 1.0.5 =
* Feature: Added new settings
* Feature: Add selected abilities to settings page
* Fixed: Confirmation Modal error
* Redesigned: Constants and AgentConfig structure

= 1.0.4 =
* Update NCF (native-custom-fields) to 1.2.8

= 1.0.3 =
* Update NCF (native-custom-fields) to 1.2.7
* Add: Singleton pattern into DI Container

= 1.0.2 =
* Fixed: Ability List page render error
* Added: Filter hooks for services and controllers
* Added: Useful Url's into the Dashboard sidebar

= 1.0.1 =
* Fixed: Admin menu label bug
* Removed: Provider logo url contained constant WP_CONTENT_DIR

= 1.0.0 =
* Initial public release

== Credits ==

Built using official WordPress packages:

* @wordpress/scripts
* @wordpress/components
* @wordpress/elements
* @wordpress/icons
* @wordpress/data

Assets:

* All images located in the Admin/assets/img folder are self created and are licensed under CC0 1.0 Universal (CC0 1.0) Public Domain Dedication.

Composer Packages:

* PHP DI - Copyright (c) Matthieu Napoli

Libraries:

* Native Custom Fields - Copyright (c) Arkenon (https://wordpress.org/plugins/native-custom-fields/)
* MCP Adapter - Copyright (c) WordPress.org Contributors, GPLv2 or later (https://github.com/WordPress/mcp-adapter)

== Source Code ==

It is available on GitHub:
* GitHub: https://github.com/Arkenon/agent-mod

== Developers ==

If you want to contribute to the plugin:
1) Download the source code and run `npm install` to install the development dependencies.
2) To install composer dependencies, run `composer install`.
3) Run `npm start` to start the development server.
4) To build the plugin, run `npm run build`.
