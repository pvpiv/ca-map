# Contributing

Thanks for helping. Bug reports, feature ideas, and pull requests are all welcome.

## Repo layout

| Path | What it is |
| --- | --- |
| `ca-map/` | The WordPress plugin itself. This folder is what gets zipped and installed. |
| `ca-map/ca-map.php` | Plugin code: settings, admin pages, ambassador portal, REST data. |
| `ca-map/map.html` | The map front end (Leaflet). |
| `ca-map/templates/` | Full-screen page template used for map and portal pages. |
| `docs/` | Setup guide and ambassador handout. |
| `examples/` | Sample CSV for the bulk club import. |

## Reporting a bug

Open an issue with the **Bug report** template. Include your WordPress version, the plugin version, what you did, and a screenshot if it's visual. Never post club passwords.

## Making a change

1. Fork the repo and create a branch from `main`.
2. Edit files inside `ca-map/`. Keep it dependency-free: no build step, no npm.
3. Test on a local WordPress site (for example [LocalWP](https://localwp.com/)): zip the `ca-map/` folder and install it via **Plugins → Add New → Upload Plugin**.
4. Run `php -l ca-map/ca-map.php` before pushing. CI runs the same check.
5. Open a pull request and fill in the checklist.

## Ground rules

- No site-specific data (real club names, coordinates, passwords) in code or examples.
- Anything user-facing should work for any region, not just one state or country.
- Escape output (`esc_html`, `esc_attr`, `esc_url`) and check nonces on every admin form.

## Releases

Maintainers tag a version (`git tag v1.2.0 && git push --tags`). GitHub Actions builds `ca-map.zip` and attaches it to the release.
