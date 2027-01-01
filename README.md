
By samiha binte zaman

# AKNET PC builder (prototype)

A live PC builder for [aknet.com.bd](https://aknet.com.bd). Shoppers pick parts and the builder checks they fit together while a 3D model of the PC assembles.

**Status:** prototype. It runs as a single page with a snapshot of the store's catalogue, taken on 31 December 2026. It is **not** installed on the store yet and makes no calls to the store.

## What's here

| Path | What it is |
|---|---|
| `index.html` | The whole builder in one file. Open it in a browser. 3D uses Three.js r128 from cdnjs. |
| `data/builder_data.json` | The catalogue the builder uses: 4,874 products across 14 part types, with compatibility fields. |
| `data-tools/scrape.py` | Reads the public category listings on aknet.com.bd (names, prices, stock). |
| `data-tools/specs.py` | Reads the public spec tables on product pages. |
| `data-tools/gen.py` | Turns the listings and specs into `data/builder_data.json`. |
| `data-tools/inputs/` | Inputs for `gen.py`: listings, specs, maker-checked GPU lengths and case limits, GPU reference power figures with sources. |

To rebuild the data, run these from `data-tools/`: `python3 scrape.py`, then `python3 specs.py`, then `python3 gen.py`. After that, paste the new JSON into the `const DATA=` line of `index.html`.

## Features

- **Compatibility checks:** CPU socket, memory type (DDR3/4/5), board size vs case, GPU length vs case, CPU generation on LGA1151/LGA1200, RAM sticks vs slots, cooler socket, PSU wattage.
- **Search:** typo-tolerant search in every part row.
- **Out-of-stock items:** shown last, with a wishlist option.
- **Suggestions:** per-use suggestions and upgrade tips. All optional, nothing forced.
- **Guides:** budget and power target sliders, plus a cooling check.
- **Wishlist:** works for any part. "Save build" stores Your build 1, 2… in the wishlist.
- **3D view:** four case sizes drawn to scale, realistic and blueprint views, RGB lighting only on RGB parts, and parts you can rearrange.

## Security notes (read before installing on the store)

- **No secrets here.** This repo holds no passwords, API keys, database names or server details. Keep it that way: never commit `config.php`, `admin/config.php`, `.env` files or database dumps.
- **Customer data stays out.** The only data is the public catalogue. No customer or order data is included.
- **Wishlist and saved builds:** in the prototype they're kept in the visitor's own browser (localStorage). On aknet.com.bd, saving a part also uses OpenCart's own `account/wishlist/add` route with the shopper's session.
- **"Add to cart" is a placeholder.** It changes nothing. Any real cart integration must use OpenCart's own cart route with server-side price and stock checks. Never trust prices sent from the browser.
- **Plan for going live:** build and test everything on a password-protected staging copy first, with customer data removed and email and payments disabled. Get explicit approval before anything touches the live store.

## Live stock feed (OpenCart add-on)

`opencart/catalog/controller/extension/pcbuilder/feed.php` is a read-only OpenCart 3 controller:
`index.php?route=extension/pcbuilder/feed&cat=gpu` (or `cat=all`). It returns `[product_id, name, price, state, stock_label]` for the builder's 14 part categories:

- **State values:** 0 means in stock, 1 means not in stock, 2 means no price.
- **What it reads:** only public catalogue fields, using the store's own price, special-offer and tax rules.
- **What it never does:** it never writes to the database, and it never touches customers, orders or settings.
- **Input:** the only input is `cat`, which must be on a whitelist.
- **Caching:** results are cached for 5 minutes in the store's cache folder.

`tools/pcb_feedcheck.php` is a command-line check that runs on the server, outside the web folder.

**Status:** installed and tested on the password-protected staging copy only (31 Dec 2026). 42 of 42 random products matched the live site's prices and stock.

## Builder page on the store (OpenCart add-on)

- **`opencart/catalog/controller/extension/pcbuilder/page.php`** together with **`catalog/view/theme/default/template/extension/pcbuilder/page.twig`** make the store page `index.php?route=extension/pcbuilder/page`. The page uses the theme's own header, footer and breadcrumb, and reads nothing from the database.
- **`opencart/catalog/view/javascript/pcbuilder/index.html`** is the builder (the same file as `index.html` at the root). The page loads it in a frame, so the builder and the theme can't break each other's styles.
- **Live data:** on an aknet.com.bd address, the builder calls the feed once on load. The feed updates prices and stock, marks products the store no longer lists, and adds new products as "Details coming soon". Those can go on the wishlist, but can't be added as core parts until their specs are checked.
- **Fallback:** if the feed can't be reached, the builder keeps its built-in data.

**Status:** installed on staging only (31 Dec 2026). File checksums were verified on the server, and the page renders with no PHP errors. A browser click-through is waiting on the staging DNS record.

## Add to cart

On an aknet.com.bd address, **"Add to cart"** puts each in-stock part into the customer's own cart. It uses OpenCart's normal `checkout/cart/add`, the same as the store's own buttons. Nothing is bought, and prices come from the store, never from the browser.

- **Skipped parts:** parts that are out of stock, not yet spec-checked, or need a product option are skipped, and the reason is shown.
- **Next step for the customer:** "Go to cart" opens the store's cart.
- **Elsewhere:** in the prototype preview, the button only shows a message.

**Status:** on staging only, where payments are disabled. Tested with mocked store responses.

## Saved builds on customer accounts (step 5)

`catalog/controller/extension/pcbuilder/builds.php` needs one table (run on the store's own database):

```sql
CREATE TABLE IF NOT EXISTS `oc_pcb_build` (
  `build_id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `name` varchar(64) NOT NULL,
  `parts` text NOT NULL,
  `date_added` datetime NOT NULL,
  PRIMARY KEY (`build_id`),
  KEY `customer_id` (`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

- Stores only customer_id, build name, product IDs and date. Max 20 builds per customer.
- Signed-in customers only; every query is limited to their own customer_id.
- Writes need POST + `X-Requested-With: XMLHttpRequest` + same-site Origin (blocks CSRF).
- Not signed in returns 403 with `"login":true` (not 401, which can trigger browser password boxes).
- Guests keep builds in their browser; on sign-in they move to the account.

## One wishlist with the store

- The builder reads the store's own wishlist (GET builds returns `wishlist`: the signed-in customer's wishlist, or a guest's session wishlist). Anything wished on AKNET product pages shows in the builder (PC parts only).
- Adding in the builder uses the store's own `account/wishlist/add`; removing uses `builds/wishremove` (POST, same CSRF rules; works for guests too).
- The store header's wishlist count is updated after each change.

## Floating button

`catalog/controller/extension/pcbuilder/button.php` plus one event row:
`INSERT INTO oc_event (code,`trigger`,action,status,sort_order) VALUES ('pcbuilder_button','catalog/view/common/footer/after','extension/pcbuilder/button',1,0);`

## Live deployment (2027-01-01)

Deployed to aknet.com.bd (public_html), copied server-side from the tested staging copy:
- catalog/controller/extension/pcbuilder/ (feed.php, page.php, button.php, builds.php)
- catalog/view/theme/default/template/extension/pcbuilder/page.twig
- catalog/view/javascript/pcbuilder/ (index.html, .htaccess)
- DB: table `oc_pcb_build` created; `oc_event` row id 46 (`pcbuilder_button`).

Undo: `DELETE FROM oc_event WHERE code='pcbuilder_button';` removes the button at once; then delete the three
pcbuilder folders and `DROP TABLE oc_pcb_build;` (only holds saved builds). No existing file or row was changed.

## SEO (2027-01-01)

- Address: `oc_seo_url` row (store 0, language 1, query `extension/pcbuilder/page`, keyword `pc-builder`) makes
  https://aknet.com.bd/pc-builder work. page.php uses it for the canonical link and the floating button.
  Undo: `DELETE FROM oc_seo_url WHERE keyword='pc-builder';` (links fall back to index.php?route=...).
- Title, meta description, canonical; visible H1, guide and FAQ under the builder; JSON-LD (WebApplication,
  BreadcrumbList, FAQPage).
- Builder file has `noindex, indexifembedded`, so search engines index it only as part of /pc-builder.

### SEO additions (2027-01-01)
- Page title/H1 target "PC Builder BD" and "PC builder Bangladesh".
- Builder sitemap: `index.php?route=extension/pcbuilder/page/sitemap` (lists /pc-builder).
- robots.txt (live): 3 lines appended at the end (`# Sitemaps ...` and two `Sitemap:` lines). Undo: delete those 3 lines.
- Phone: floating button shows on the homepage only.
- Desktop: the builder frame is one screen tall and scrolls inside; the right column uses native CSS sticky (offset set on resize only), so it no longer shakes. Phones keep the full-height frame.
- RAM: single sticks can be 1, 2, 3 or 4 (limited by the board's slots).
