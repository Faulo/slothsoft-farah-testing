Farah Testing Package
=====================
[![Packagist Version](https://img.shields.io/packagist/v/slothsoft/farah-testing)](https://packagist.org/packages/slothsoft/farah-testing)
[![PHP Version Support](https://img.shields.io/packagist/php-v/slothsoft/farah-testing)](https://www.php.net/)
[![Documentation](https://img.shields.io/badge/docs-reference-blue.svg)](https://faulo.github.io/slothsoft-farah-testing/)
[![Test Status](https://github.com/Faulo/slothsoft-farah-testing/actions/workflows/ci-tests.yml/badge.svg)](https://github.com/Faulo/slothsoft-farah-testing/actions/workflows/ci-tests.yml)
[![license badge](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

Constraints and test suite stubs for Farah modules.

`AbstractSitemapTest` validates both the site configuration and its derived document against their own schemas. Its page traversal supports legacy sitemap output and runtime-sitemap output from configuration version 2.0.

Sitemap fixture hooks still return an `AssetInterface`; the suite configures Kernel with that asset's URL. Kernel's current-sitemap configuration itself is a `FarahUrl`.

`AbstractModuleTest` traverses local assets and checks that XML and HTML results expose a DOM whose `documentURI` equals `(string) $result->createRealUrl()`. The expected URI follows proxies and includes sanitized arguments and the normalized stream. Non-XML/HTML results are skipped by this check.

Reusable manifest, module, and sitemap checks run in the same process, exercising shared lookup caches and request state. They do not request process isolation. Concrete tests that deliberately change global configuration can use isolation for their own fixtures.

| Reusable suite                                     | Isolation decision                                                                                                     |
|----------------------------------------------------|------------------------------------------------------------------------------------------------------------------------|
| `AbstractModuleTest`                               | Share the process across asset lookup, URI, schema, and link checks so cache and lookup-order defects remain visible.  |
| `AbstractManifestTest` / `AbstractXmlManifestTest` | Share the process; strategy registration and manifest/schema checks must coexist with module lookups.                  |
| `AbstractSitemapTest`                              | Share the process; page and link resolution must work with the active sitemap and request state.                       |
| `FarahServerTestCase`                              | Keep its existing shared-process lifecycle; server and browser resources are managed by class/test setup and teardown. |

## Development

Each source class has one mirrored test file: `src/FarahServer.php` maps to `tests/FarahServerTest.php`. Keep related tests together and put `testClassExists` first among the tests. Integration tests covering multiple subjects belong in `tests/API`.

Concrete package test classes must be `final` and marked `@internal`. Their class PHPDoc names the test class and links its subject with `@see`. A stub containing only its existence test must also carry `@todo auto-generated`; remove that marker when adding behavioral tests.

Configure tests with PHPUnit attributes and mark each test method with `#[Test]`. Keep data providers static. These conventions also apply to test methods supplied by the reusable suites in `src`, whose base classes remain public and extensible.

## Persistent package data

Farah Testing stores its persistent data under `ServerEnvironment::getDataDirectory()/farah-testing`. This includes downloaded browser drivers. Preserve this entire directory between CI runs; callers do not need to manage its internal layout. Clearing Core's cache directory does not remove package data.

Core 1.15 defaults to `.data` in the current working directory, so running tests from the package root needs no custom bootstrap. Applications can override the location with `ServerEnvironment::setDataDirectory()`.

Jenkins retains `.data/farah-testing` in its existing persistent workspaces. GitHub Actions restores and saves that entire directory, with separate cache keys for each runner OS and architecture. Cold parallel jobs may each download prerequisites; subsequent runs reuse the saved package data.
