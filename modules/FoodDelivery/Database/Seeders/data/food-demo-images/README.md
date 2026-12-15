# Food delivery demo images

Drop your test images here (or pass any folder with the same structure to the seeder).

## Folder structure

```
food-demo-images/
├── cuisines/           # Cuisine icons/photos (jpg, png, webp)
├── stores/
│   ├── logos/          # Restaurant logos
│   └── banners/        # Restaurant cover banners
└── menu-items/         # Dish photos
```

Images are assigned **in filename order**, cycling if there are more items than files.

## Run the seeder

From the project root:

```bash
# Default folder (this directory) — creates 120 restaurants (see demo-catalog.json store_count)
php artisan food-delivery:seed-catalog

# Custom count for pagination testing
php artisan food-delivery:seed-catalog --count=150

# Your custom folder
php artisan food-delivery:seed-catalog --images=/path/to/your/images

# Replace previous demo restaurants (branch codes FDEMO-*)
php artisan food-delivery:seed-catalog --fresh --count=120 --images=/path/to/your/images
```

Optional env in `.env`:

```
FOOD_DEMO_IMAGES_PATH=/path/to/your/images
```

## What gets created

- 10 cuisines
- 120 approved restaurants by default (cycles the 12 templates in `demo-catalog.json`; images are reused)
- 4 menu categories × ~6 items per restaurant (with variants & add-ons on some items)
- Store timings, offers, and a demo store-owner account

Edit `store_count` in `demo-catalog.json` or pass `--count=150` to change how many restaurants are seeded.
