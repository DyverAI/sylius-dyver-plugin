# Dyver for Sylius

Connects a Sylius 2 store to [Dyver](https://dyver.ai). Dyver reads the store's taxons and attributes, keeps an
output template for every category, enriches the merchant's products and writes them back into
the store as drafts. All mapping happens in Dyver; the plugin exposes the store to Dyver, checks
that every request comes from Dyver, and saves what Dyver sends through Sylius's own services.

![The Dyver page in the Sylius admin, connected, with the products Dyver sent](docs/images/connection.png)

![A product written by Dyver: name, slug, descriptions and meta fields in every store language](docs/images/product-translations.png)

## Install

Requirements: Sylius 2.2 or later, PHP 8.2 or later, and a store Dyver can reach from the internet over
https.

```bash
composer require dyver/sylius-dyver-plugin
bin/console doctrine:migrations:migrate
```

With Symfony Flex, the Flex recipe registers the bundle and adds
`config/packages/dyver_sylius_dyver.yaml` and `config/routes/dyver_sylius_dyver.yaml`. Without
Flex, do that by hand. Register the bundle in `config/bundles.php`:

```php
Dyver\SyliusDyverPlugin\DyverSyliusDyverPlugin::class => ['all' => true],
```

import its configuration in `config/packages/dyver_sylius_dyver.yaml`:

```yaml
imports:
  - { resource: '@DyverSyliusDyverPlugin/config/config.yaml' }
```

and import its routes in `config/routes/dyver_sylius_dyver.yaml`:

```yaml
dyver_sylius_dyver_admin:
  resource: '@DyverSyliusDyverPlugin/config/routes/admin.yaml'
  prefix: '/%sylius_admin.path_name%'

dyver_sylius_dyver_shop:
  resource: '@DyverSyliusDyverPlugin/config/routes/shop.yaml'
```

## Connect the store

1. In Dyver open **Account › Channels › Sylius** and click **Create connection key**.
2. In the Sylius admin open **Configuration › Dyver**, paste the key, check the store URL and click
   **Connect**.

The plugin registers the store with Dyver and receives a secret unique to this store, sealed in the
database with a key derived from the kernel secret. It then confirms with a request signed by that
secret, and Dyver calls the store back before the connection is used. Within minutes Dyver has a
template for every category of the store. **Disconnect** on the same page cuts Dyver off at once.

`DYVER_API_URL` points the plugin at another Dyver environment; it defaults to
`https://api.dyver.ai`.

## What Dyver writes

- Products are matched by code. A new one is created **disabled and in no channel**: price,
  stock, channels and going live stay with the merchant.
- Texts for every locale the store sells in: name, slug (generated when empty), descriptions, meta
  fields. Dyver writes the default locale's text and the other locales' translations in one go.
- The category's taxon as the main taxon, linked together with its parents (not the root), so the
  product shows on each of their pages.
- Values for the store's existing attributes; Dyver never creates attributes or select choices.
- Options and variants by code; existing variants are never removed.
- Images, downloaded and stored through Sylius. When Dyver sends images they become the product's
  images, replacing any already there, including ones the merchant uploaded. When it sends none, or
  none can be downloaded, the product keeps its images. Only from public internet addresses (Symfony's `NoPrivateNetworkHttpClient` checks every redirect), 20 seconds and
  15 MB each, and 120 seconds of downloading per push; what is skipped comes back to Dyver as a
  warning.

## Request signing

Both directions sign with HMAC-SHA256, each with its own key derived from the shared secret, so a
request signed for one side can never be replayed at the other:

- key: `HMAC-SHA256(secret, "dyver-to-store")`, or `"store-to-dyver"` for requests to Dyver
- headers: `X-Dyver-Timestamp` (unix seconds), `X-Dyver-Request-Id` (a fresh UUID) and
  `X-Dyver-Signature`, the lowercase hex HMAC of
  `{timestamp}\n{request id}\n{METHOD}\n{request URI with query}\n{body}`

The store refuses a request older or newer than 5 minutes, or a request id it has already seen.
It answers `401 {"error":"invalid_signature"}` or `{"error":"replayed_request"}`, and
`409 {"error":"not_connected"}` while it has no connection.

## Endpoints called by Dyver

| Method | Path                                   | Purpose                                                                                                  |
| ------ | -------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| GET    | `/dyver/v1/store`                      | The platform, its versions, the store's main language and every language it sells in                     |
| GET    | `/dyver/v1/categories?language=`       | Every taxon in tree order, with the products linked to it and those linked to none of its children       |
| GET    | `/dyver/v1/schema?language=&category=` | Product fields with their limits, attributes and options, with how many of the taxon's products use each |
| POST   | `/dyver/v1/upsert`                     | Up to 100 products, each with its texts per language; answers `{ key, accepted, created, reasons[] }`    |

These four calls and their JSON are the Dyver store protocol, the same for every platform Dyver has a
plugin for.
A category is a taxon and its id is the taxon's code; a product's key is its code.

Sylius has no attribute set per category, so the schema counts, per attribute, how many products
under the taxon carry it. Dyver builds its templates from those counts.

## Development

The plugin is developed in Dyver's private monorepo and published here on each release, so open
issues here but expect changes to arrive as release commits. The `bin/` scripts assume Dyver's local
stack, a Sylius-Standard demo store with its fixtures at http://localhost:8090 (admin `sylius` /
`sylius`) on a Docker network named `dyver_dyver-net`; elsewhere, point them at your own Sylius and
MySQL.

`bin/phpstan` runs PHPStan (level max, with the Doctrine extension) inside that container, and
`bin/ecs` checks the Sylius coding standard (`bin/ecs --fix` applies it).

Tests run on Sylius's [Test Application](https://docs.sylius.com/plugins-development-guide/test-application)
(`sylius/test-application`), configured in `tests/TestApplication/`, with the demo store's MySQL
and a database of their own. `bin/test init` installs the dev dependencies and loads the default
fixtures; run it once, and again after a migration changes. `bin/test` then runs PHPUnit, and
takes PHPUnit's arguments, such as `bin/test --filter Upsert`. Functional tests boot Sylius and call
the signed endpoints through the kernel; each cleans up the products it creates.

## License

MIT. See [LICENSE](LICENSE).
