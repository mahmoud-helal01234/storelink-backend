# Flutter contract audit scope

Reference: supplied storelink-Phase_2.zip (SHA-256 7c6fddfb0612d7199110eaea89df9f13313a8b037d78c8b2b24178996bcb1602).

The route suite checks 54 mobile method/path/controller contracts derived from customer, store_module and shared_resources data sources or agreed integrations. The feature suite executes selected requests against the isolated SQLite Laravel app. Flutter/Dart execution and live end-to-end tests are separate, not implied by these checks.

Known client-side gaps in the supplied ZIP: owner reviews calls POST reviews instead of GET store/reviews; legacy store/details consumer requires navigation review; offer create omits category_id; offer edit omits editable fields; profile edit legacy source sends address/description instead of localized fields and may try uploading existing remote image paths. Customer StoreModel stringifies interior image objects rather than extracting image_path. Shared logout expects a consistent boolean status envelope once integrated.

Inherited Cart, Checkout, Orders, Promo, geographic/admin and drivers routes are not rebuilt automatically. Missing controller classes are explicitly tracked as known debt in the route audit; they are not considered working endpoints. No production data or external notifications are used by CI.
