# CA Map setup guide

About 20 minutes, plus about 2 minutes per club. You need to be able to log in to your WordPress site as an admin, the account that can install plugins.

## 1. Install the plugin

1. Download `ca-map.zip` from this repo. Don't unzip it.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**.
3. Choose `ca-map.zip`, click **Install Now**, then **Activate**.

A new **CA Map** item appears in the left menu.

## 2. Make two pages

**Map page**
1. **Pages → Add New**. Title it "Map".
2. Click the **+**, search for **Shortcode**, and add it.
3. Type `[ca_map]` in it.
4. **Publish**. The address will be something like `yoursite.com/map/`.

**Ambassador login page**
1. **Pages → Add New**. Title it "CA Profile".
2. Add a Shortcode block with `[ca_portal]`.
3. **Publish**. Note its address, for example `/ca-profile/`.

Tip: a full-width page template looks best for the map. In the page settings on the right, look for **Template** and pick a "full width" or "no title" option if your theme has one.

## 3. Settings

Go to **CA Map → Settings**:

| Setting | What to put |
| --- | --- |
| Map title | e.g. "Pennsylvania Pokémon GO Communities" |
| Area name | e.g. "Pennsylvania" |
| Regions | Optional, e.g. `West, Central, East`. Each club gets a region color. |
| Map center / Start zoom | Optional. Leave the center empty and the map fits all your clubs. |
| Map boundary | Optional `south, west, north, east`. Stops pins being placed in the wrong state and makes address search prefer your area. |
| Login page | The address of your CA Profile page, e.g. `/ca-profile/` |
| Accent color | Your brand color |

Click **Save settings**.

## 4. Add your clubs

Go to **CA Map → Communities** and click **+ Add community**. For each club:

- **Club name**: as it appears on Campfire.
- **Town**: the main town. It's also used for the short link (`yoursite.com/town`).
- **Username**: optional. It defaults to the town name.
- **Region**: if you set regions.
- **Map pin**: open Google Maps, **long-press** (phone) or **right-click** (computer) the usual meetup spot, and copy the two numbers, e.g. `40.6369, -74.2667`.
- **Ambassadors**: names separated by commas.
- **Campfire share link**: in Campfire, open the club, tap **Share**, and copy the link.

Click **Add community**. A green box shows the club's **login page, username and password**. Copy it and send it to that club's ambassadors right away, because the password is only shown once. If it gets lost, click **New password** on that club's row.

## 5. Get meetups on the map

Meetups come from **cmpf-tools.de**, a free Campfire tracker. Each club has to be added there once:

1. Go to [cmpf-tools.de](https://cmpf-tools.de) and add or track each club using its Campfire link.
2. Back in WordPress, click **Refresh meetups now** at the bottom of the Communities page.

Meetups then refresh on their own every few minutes. If a club's meetups don't show up, check that cmpf-tools has refreshed that club recently.

## 6. Hand it over to your ambassadors

Send each club the [Ambassador Handout](AMBASSADOR-HANDOUT.md) with their login. They can add their own:
- Cover photo and logo
- Description and usual meetup spot
- Instagram, Discord, Facebook, TikTok, YouTube, Linktree, website
- Exact map pin
- Bios and photos for each ambassador
- A new Campfire link, if they switch clubs
- Their short link

Changes show on the map as soon as they hit **Save profile**.

## 7. Turn off caching for the map pages

Caching plugins (WP Rocket, LiteSpeed, W3 Total Cache, or your host's "Performance" plugin) can show an old copy of the map. The plugin already tells caches to skip these pages, but some hosts ignore that. If edits don't show up:
- In your caching plugin, exclude the **Map** and **CA Profile** pages. Some plugins ask for page IDs: hover over the page in **Pages** and read `post=123` from the link.
- Clear or purge the cache once.

## Troubleshooting

| Problem | Fix |
| --- | --- |
| Map is blank | Make sure the page has exactly `[ca_map]` in a Shortcode block, not a Paragraph block. |
| Edits or photos don't show | It's the cache, see step 7. |
| Meetups missing | Make sure the club is on cmpf-tools.de and has been refreshed there, then click **Refresh meetups now**. Also check the club's Campfire link and that "Show my Campfire meetups" is on in its profile. |
| County is blank or shows "Other" | Type it into the County box on the club's row and click **Save**. |
| "Location must be inside this map's area" | The pin is outside your Map boundary. Fix the pin or widen the boundary. |
| Ambassador forgot their password | **New password** on their row, then send it to them. |
| Upload too large | Your host limits uploads. The portal shrinks photos automatically, but very large phone photos can still fail. Try a smaller image. |
