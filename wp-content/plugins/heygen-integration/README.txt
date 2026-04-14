=== HeyGen Integration for Canadian Gigs ===
Contributors: canadiangigs
Tags: heygen, ai, video, avatar, wp-cli
Requires at least: 5.6
Tested up to: 6.5
Requires PHP: 7.2
Stable tag: 1.0.0
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Integrates HeyGen AI avatar video generation into WordPress with an admin
settings page, an embed shortcode, and a `wp heygen` WP-CLI command set.

== Description ==

This plugin wires the HeyGen v2 REST API into WordPress so editors can:

* Store an API key under **Settings → HeyGen** (with a connectivity test on save).
* Embed previously-generated videos with `[heygen_video id="abc123"]`.
* Drive the API from the terminal with the `wp heygen` WP-CLI command set,
  which mirrors HeyGen's official CLI (avatars, voices, generate, status, wait).

It is intentionally dependency-free — every request goes through `wp_remote_request()`
so it honours the WordPress HTTP API filters, proxies and SSL handling.

== Installation ==

1. Upload the `heygen-integration` directory to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** screen.
3. Visit **Settings → HeyGen** and paste your HeyGen API key. Saving the form
   performs a `GET /v2/voices` round-trip to verify the credentials.

== Shortcode ==

`[heygen_video id="VIDEO_ID" width="640" height="360" controls="true" autoplay="false" poster=""]`

The shortcode looks up the video status via `GET /v1/video_status.get`, caches
the result in a transient, and renders an `<video>` tag pointing at the
returned `video_url`. Videos that are not yet finished render nothing for
visitors but show a status note for administrators.

== WP-CLI ==

    wp heygen avatars [--format=table|json|yaml|csv|ids] [--fields=...]
    wp heygen voices  [--language=en] [--format=...]
    wp heygen generate --avatar=<id> --voice=<id> --text="..." [--title="..."]
                       [--text-file=path] [--width=1280] [--height=720]
                       [--background=#ffffff] [--test=true|false]
                       [--wait] [--timeout=600] [--porcelain]
    wp heygen status <video_id> [--format=table|json|yaml]
    wp heygen wait   <video_id> [--timeout=600] [--interval=5] [--porcelain]

`--porcelain` plays nicely with shell scripting:

    VID=$(wp heygen generate --avatar=Anna --voice=en_us_001 \
                              --text="Welcome to Canadian Gigs" --porcelain)
    URL=$(wp heygen wait "$VID" --porcelain)
    echo "Ready: $URL"

== Changelog ==

= 1.0.0 =
* Initial release: API client, settings page, shortcode, WP-CLI command set.
