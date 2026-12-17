# Changelog

All notable changes to `flatblog-engine` will be documented in this file

## 0.0.1 - 2019.05.23

Made first prerelease
Added .webmanifest file type, to file types that will not be deleted when building a site

## 0.0.2 - 2020.03.27

Implemented new variables for posts:

* alt
* feature_post
* seo_title
* seo_description
* seo_keywords
* fb_url
* header_image

## 0.0.3 - 2020.03.28

Implemented better slug generation for categories, to support danish characters and spaces

## 0.0.4 - 2020.03.28

Fixed issue with transformation of the danish letters æ, ø, å

## 0.0.5 - 2020.03.28

Fixed issue where post images would not get copied to the right destination

## 0.0.6 - 2020.03.28

Switched slug package to be able to support Netlify build process, since these does not have the intl extension

## 0.0.7 - 2020-04-04

Implemented thumbnails variable in settings file

Implemented ability to give an array of related posts in a posts settings file and have these post available at build-time

## 0.1.0 - 2021.01.14

Added .webp image filetype

## 0.1.1 - 2021.01.14

Fixed issue with `SettingsReferenceHandler`, where a `NULL` would trigger an exception

## 0.2.0 - 2021.07.28

Implemented `Import` feature to settings parser, which makes it possible to import other yaml files into a settings yaml file

## 0.2.1 - 2021.07.28

Bumbped up `Flysystem` version to avoid vulnerability

## 2.0.0 - 2026.12.17

A modernised engine for new sites. The site format is unchanged; see `docs/upgrading.md` to move a 0.x site when it next needs work.

**Breaking**

* PHP 8.4 or newer is required (tested on 8.4, 8.5 and 8.6). On Netlify set `PHP_VERSION = "8.5"`, in the same commit as the engine upgrade.
* CommonMark is the default Markdown parser. The HTML is equivalent, not byte-identical; `markdown: parsedown` in `config.yml` keeps the old output exactly.

**Changed**

* Dependencies updated: Flysystem 3, symfony/yaml 8, illuminate/collections 13, Blade 4.17 (Blade 5.2 behaviour kept), Carbon 3, PHPUnit 13.
* `build/` is no longer wiped: only changed files are written, and only files the engine wrote are deleted. A failed build leaves `build/` untouched. `--dry-run`, `--strict` and `--clean` added.
* Compiled templates are kept per engine version (`temp/views-…`), so upgrading needs no cleanup of `temp/`.
* PHP warnings no longer end up in pages; they are collected, grouped and listed after the build.
* Fixed: dead category links with special characters, the post index vanishing without `posts.paginate-lists-at`, `pages.frontpage` with capitals, the sitemap without `posts.prefix`, `{{ $x or 'default' }}`, spaces after `file:`/`dir:`, and `create:post` writing incomplete posts.

**Added (all opt-in)**

* `flatblog watch --stdio` and `build --json`: a warm rebuild process and an NDJSON event protocol (`docs/protocol.md`).
* `@vite([...])` Blade directive and a Vite plugin in `vite-plugin/` (not yet published to npm).
* Image pipeline under `images:` in `config.yml`: resizing, WebP/AVIF, nested paths and a content-hash cache.
* CLI for people and coding agents: `check`, `list`, `explain`, `schema`, `delete`, `add:images`, complete `create:page`/`create:post`, all with `--json`; destructive commands dry-run unless given `--yes`.
* `flatblog agents:init` writes `AGENTS.md`, `CLAUDE.md` and a Claude Code skill into a site. Topic docs for every site rule in `docs/`.

## 2.0.1 - 2026.12.17

* PHP 8.3 or newer is enough: Netlify's build image offers PHP up to 8.3, so 2.0.0's PHP 8.4 requirement made it unusable there. Set `PHP_VERSION = "8.3"` on Netlify. Tested on PHP 8.3, 8.4, 8.5 and 8.6; output is identical on all of them.
* symfony/yaml 7.4 or 8 (7.4 LTS on PHP 8.3).
