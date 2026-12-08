# WordPress Plugins

Lightweight, dependency-free WordPress plugins for content analysis, analytics and SEO. They are built for Turkish-language sites, but nothing in them is site-specific.

| Plugin | What it does |
|---|---|
| [Anahtar Kelime Yoğunluğu](anahtar-kelime-yogunlugu) (Keyword Density) | Shows the count and percentage of single words and 2-, 3- and 4-word phrases in an article. It updates live in the editor before publishing, and an admin tool can analyze any published URL, including theme-generated pages and pages on other sites. Optional Turkish stemming groups inflected forms (*işyerinde, işyerlerinde → işyeri*). Works with the Classic and Block editors. |
| [Açılış Sayfası Takibi](acilis-sayfasi-takibi) (Landing Page Tracker) | Tracks which page visitors land on, day by day, and separates Google organic, Google Ads, direct and other traffic. **Privacy-friendly:** no cookies, no stored IP addresses and no external services. |
| [Özel Sayfa Şema](ozel-sayfa-sema) (Per-page Schema & Meta) | Adds a custom meta description and a custom JSON-LD schema box to every post and page. It detects popular SEO plugins and avoids printing a duplicate meta description. |

## Installation

1. Copy the plugin folder into `wp-content/plugins/`, or zip the folder and upload it under **Plugins → Add New → Upload Plugin**.
2. Activate it under **Plugins**.

## Requirements

- WordPress 5.0 or later
- PHP 7.0 or later (7.2+ for the Landing Page Tracker)

The admin interfaces are in Turkish.

## License

[GPL-2.0-or-later](LICENSE), the same license as WordPress.
