# CA Map

A WordPress plugin that puts your area's Pokémon GO communities on one interactive map, with upcoming Campfire meetups. Each community gets its own login and keeps its own profile up to date.

Built for the New Jersey ambassadors at [njpogo.com/map](https://njpogo.com/map/) and shared for any Community Ambassador team.

## What you get

- **Map of every club** with its logo, town, distance, and a "Near me" button. Search works by club, town, ambassador name, or any address.
- **Club cards** with cover photo, description, usual meetup spot with directions, social links, a "Join on Campfire" button, and ambassador bios.
- **Upcoming Campfire meetups** shown as pins. CA-hosted meetups get the CA star. Meetups come from [cmpf-tools.de](https://cmpf-tools.de) and refresh every few minutes.
- **Ambassador portal**: each club logs in and edits its own photo, logo, socials, bio, map pin and Campfire link. You don't have to do it for them.
- **CSV import**: add all your clubs from a Google Sheet at once (see [`clubs-example.csv`](examples/clubs-example.csv)). Re-uploading only adds new clubs.
- **Built-in full-screen page layout** for the map and login pages, so there's no template to set up.
- **Short links** like `yoursite.com/townname` that open the map on that club.
- **Link previews** in Discord and iMessage show the club's name and logo.
- Works on phones, with light and dark mode.

## Install

1. Download `ca-map.zip` from the [latest release](https://github.com/pvpiv/ca-map/releases/latest).
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the zip, then **Install Now** and **Activate**.
3. Follow the [Setup Guide](docs/SETUP-GUIDE.md). It's written for people who don't use WordPress much.

Send your ambassadors the [Ambassador Handout](docs/AMBASSADOR-HANDOUT.md). Want to help improve the plugin? See [CONTRIBUTING.md](CONTRIBUTING.md).

## Requirements

- WordPress 6.0+ and PHP 7.4+.
- Your clubs need to be on Campfire. For meetups to show, each club must also be imported at [cmpf-tools.de/tracker/club/import](https://cmpf-tools.de/tracker/club/import).

## Notes

- Map tiles come from Esri and address search from OpenStreetMap. Both are free and need no API key.
- Club data is stored in your own WordPress database. Passwords are stored hashed.
- Not affiliated with Scopely, Niantic, Campfire, The Pokémon Company, or cmpf-tools. Pokémon and Pokémon GO are trademarks of their respective owners.

## License

MIT, see [LICENSE](LICENSE).
