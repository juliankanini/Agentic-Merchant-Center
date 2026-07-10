=== Agentic Merchant Center ===
Contributors: Julian Kanini / ChatGPT assisted consolidation
Requires at least: 6.0
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPL-2.0-or-later

A single merchant-facing control center for making a WordPress/WooCommerce site AI-agent ready and agent-controllable.

== What this version changes ==
Instead of exposing the merchant to several bundled plugin interfaces, this version provides one top-level admin menu:
Agentic Merchant

Inside that menu the merchant gets tabs:
- Overview
- Business & Discovery
- Content for AI
- ChatGPT / MCP Control
- Store Commerce
- WebMCP Tools
- Bots & Analytics
- Endpoints
- Credits

The original source plugin menus are hidden by default, but their implementations remain bundled internally.

== Source attribution ==
This package bundles and credits implementation work from:
- Easy MCP AI 1.5.0
- Shopping Agent with UCP 1.0.11
- WebMCP Bridge 1.6.0
- Mescio for Agents 1.6.9
- AI-Ready WP 4.1.0
- VigIA 1.10.2
- WP Markdown for Agents

== Installation ==
1. Deactivate the standalone source plugins first.
2. Upload and activate this plugin.
3. Open Agentic Merchant in the WordPress admin.
4. Save Settings > Permalinks once.
5. Configure tabs from left to right.

== Important ==
This is a productized bundled-module consolidation with one merchant UI. It is not yet a full namespace-level rewrite of all source code into one codebase. That would be the next clean engineering step for public/commercial distribution.
