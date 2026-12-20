# Contributing

Thanks for helping. Bug reports, feature ideas, and pull requests are all welcome.

## Repo layout

| Path | What it is |
| --- | --- |
| `ca-map/` | The WordPress plugin itself. This folder is what gets zipped and installed. |
| `ca-map/ca-map.php` | Plugin code: settings, admin pages, ambassador portal, REST data. |
| `ca-map/map.html` | The map front end (Leaflet). |
| `ca-map/templates/` | Full-screen page template used for map and portal pages. |
| `setup/` | Setup guide, example clubs CSV, and the ambassador handout. |

## Reporting a bug

Open an issue with the **Bug report** template. Include your WordPress version, the plugin version, what you did, and a screenshot if it's visual. Never post club passwords.

## Making a change

1. Fork the repo and create a branch from `main`.
2. Edit files inside `ca-map/`. Keep it dependency-free: no build step, no npm.
3. Test on a local WordPress site. With [Docker](https://www.docker.com/products/docker-desktop/) running:
   ```sh
   docker compose up -d
   docker compose run --rm cli wp core install --url=http://localhost:8080 --title=CA-Test --admin_user=admin --admin_password=admin --admin_email=a@b.co --skip-email
   docker compose run --rm cli wp plugin activate ca-map
   ```
   Open http://localhost:8080/wp-admin (admin / admin). The `ca-map/` folder is mounted live, so edits show on refresh. `docker compose down -v` wipes the test site.
4. Run `php -l ca-map/ca-map.php` before pushing. CI runs the same check.
5. Open a pull request and fill in the checklist.

## Ground rules

- No site-specific data (real club names, coordinates, passwords) in code or examples.
- Anything user-facing should work for any region, not just one state or country.
- Escape output (`esc_html`, `esc_attr`, `esc_url`) and check nonces on every admin form.

## Releases

Maintainers tag a version (`git tag v1.2.0 && git push --tags`). GitHub Actions builds `ca-map.zip` and attaches it to the release.
