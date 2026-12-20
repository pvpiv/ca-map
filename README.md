# CA Map

A WordPress plugin that puts your area's Pokémon GO communities on one interactive map, with upcoming Campfire meetups. Each community gets its own login and keeps its own profile up to date.

Built for the New Jersey ambassadors at [njpogo.com/map](https://njpogo.com/map/) and shared for any Community Ambassador team.

## What you get

- **Map of every club** with its logo, town, distance, and a "Near me" button. Search works by club, town, ambassador name, or any address.
- **Club cards** with cover photo, description, usual meetup spot with directions, social links, a "Join on Campfire" button, and ambassador bios.
- **Upcoming Campfire meetups** shown as pins. CA-hosted meetups get the CA star. Meetups come from [cmpf-tools.de](https://cmpf-tools.de) and refresh every few minutes.
- **Ambassador portal**: each club logs in and edits its own photo, logo, socials, bio, map pin and Campfire link. You don't have to do it for them.
- **Short links** like `yoursite.com/townname` that open the map on that club.
- **Link previews** in Discord and iMessage show the club's name and logo.
- Works on phones, with light and dark mode.

## Install

1. Download [`ca-map.zip`](ca-map.zip).
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the zip, then **Install Now** and **Activate**.
3. Follow the [Setup Guide](SETUP-GUIDE.md). It's written for people who don't use WordPress much.

Send your ambassadors the [Ambassador Handout](AMBASSADOR-HANDOUT.md).

## Requirements

- WordPress 6.0+ and PHP 7.4+.
- Your clubs need to be on Campfire, and tracked on cmpf-tools.de if you want meetups on the map.

## Notes

- Map tiles come from Esri and address search from OpenStreetMap. Both are free and need no API key.
- Club data is stored in your own WordPress database. Passwords are stored hashed.
- Not affiliated with Niantic, Campfire, or cmpf-tools. Pokémon and Pokémon GO are trademarks of their respective owners.

## License

MIT, see [LICENSE](LICENSE).
