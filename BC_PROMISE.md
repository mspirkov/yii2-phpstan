# Backward compatibility promise

Starting with 1.0.0, `mspirkov/yii2-phpstan` follows [Semantic Versioning](https://semver.org): given a version `MAJOR.MINOR.PATCH`, a backward incompatible change to the public API described below only ships in a new major version. This document defines that public API, lists what is internal, and describes what each kind of release may change. Releases before 1.0.0 made no such promise.

## Public API

Only the following is covered by this promise:

- `extension.neon`, included by [`phpstan/extension-installer`](https://github.com/phpstan/extension-installer) or by its path `vendor/mspirkov/yii2-phpstan/extension.neon`.
- The parameters under `parameters.mspirkovYii2`, described in [docs/configuration.md](docs/configuration.md), including the `enabled` parameter of every rule: their names and the shape of the values they accept.
- The name of every rule listed in [README.md](README.md#rules-at-a-glance), such as `noDirectSuperglobals`, and the group it belongs to, which decides whether `enableValidationRules` switches it.
- The error identifier of every rule: `mspirkovYii2.` followed by the rule's name, such as `mspirkovYii2.noDirectSuperglobals`, used in `ignoreErrors`, in `@phpstan-ignore` comments and in the baseline.
- The type extensions described in [docs/type-extensions.md](docs/type-extensions.md): what each of them resolves.
- The versions of PHP, Yii2 and PHPStan the package supports, as declared in `composer.json` (see [Supported versions](#supported-versions)).

## Internal code

Everything not listed above is internal and may change in any release, including a patch release, without notice. In particular:

- Every class in `src/`, rules and type extensions included, all marked `@internal`: its name, its constructor and dependencies, and its methods. The classes are `final`. Registering a rule class yourself under `rules` or `services`, or using any of these classes in your own PHPStan extension, is not supported: switch a rule with its `enabled` parameter. This includes the constants of `MSpirkov\Yii2\PHPStan\Rules\Identifiers`: write the identifier itself instead.
- The services `extension.neon` registers, with their tags and arguments, and its `conditionalTags`. Don't reference them in your own config.
- The exact errors a rule reports, with their messages, and the exact types a type extension resolves, see [Analysis results](#analysis-results).
- Tests, fixtures and development tooling. They aren't part of the installed package.

## What a release may change

| Change                                                                                | Patch | Minor | Major |
| ------------------------------------------------------------------------------------- | :---: | :---: | :---: |
| Fix a false positive, a wrong message, a wrong type or a crash                        |  ✅   |  ✅   |  ✅   |
| Make a rule or a type extension skip a case it turned out to get wrong                |  ✅   |  ✅   |  ✅   |
| Change internal code                                                                  |  ✅   |  ✅   |  ✅   |
| Support a new version of PHP, Yii2 or PHPStan                                         |  ✅   |  ✅   |  ✅   |
| Raise the minimum PHPStan version within its current major version                    | ✅ ¹  |  ✅   |  ✅   |
| Add a rule or a type extension                                                        |  ❌   |  ✅   |  ✅   |
| Make a rule or a type extension handle cases it skipped before                        |  ❌   |  ✅   |  ✅   |
| Reword the message of an error                                                        |  ❌   |  ✅   |  ✅   |
| Add a parameter or let one accept new values, keeping the current behavior by default |  ❌   |  ✅   |  ✅   |
| Change the default value of a parameter                                               |  ❌   |  ✅   |  ✅   |
| Deprecate a rule or a parameter                                                       |  ❌   |  ✅   |  ✅   |
| Raise the minimum PHP or Yii2 version                                                 |  ❌   |  ✅   |  ✅   |
| Rename or remove a rule or a parameter, or remove a type extension                    |  ❌   |  ❌   |  ✅   |
| Make a parameter reject values it accepted before                                     |  ❌   |  ❌   |  ✅   |
| Move a rule to the other group                                                        |  ❌   |  ❌   |  ✅   |
| Drop support for a major version of PHPStan                                           |  ❌   |  ❌   |  ✅   |

1. Only when a newer PHPStan release breaks a rule or a type extension and the fix needs it. The package is built on PHPStan internals, which can change in its minor and patch releases.

Raising a minimum version doesn't break an existing project: Composer won't install a release whose requirements the project doesn't meet, and keeps the last release that it does meet.

## Deprecations

Before a rule or a parameter is renamed or removed in a major version, it's deprecated in a minor version first: marked as deprecated in [README.md](README.md) and [docs](docs), with what to use instead, and mentioned in the release notes. A deprecated rule or parameter keeps working until the next major version. Renaming a rule renames its error identifier too, and [UPGRADE.md](UPGRADE.md) describes what to change for each major version.

## Analysis results

A rule exists to find errors in your code, and what it finds isn't frozen. Rules learn new cases in minor versions and stop reporting false positives in any version, and new rules come in minor versions, on by default like the others. Type extensions resolve types the same way, and PHPStan's own rules check your code against those types: a more precise type can bring an error from PHPStan itself, such as a call to a method the resolved class doesn't have, and a fixed type can take an error away. So after any update, even a patch one, PHPStan may report errors it didn't report before, or stop reporting errors it reported before.

An error keeps its identifier until the next major version, while its message may be reworded in a minor version. Ignore errors by identifier rather than by message where you can, and turn a new rule off with its `enabled` parameter until your code passes it. Treat the first PHPStan run after an update like the first one after updating PHPStan itself: review the errors that changed, then fix the new ones or regenerate the baseline.

## Supported versions

Fixes go into the latest release only. They aren't backported to older minor or major versions.

The supported versions of PHP, Yii2 and PHPStan are their stable releases allowed by the `require` section of `composer.json`. Versions that the constraints allow but that have no stable release yet, such as a PHP version still in development, are supported on a best-effort basis and aren't covered by this promise.
