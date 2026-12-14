# Dependency patches

The PHP 8.4 nullable-parameter patches are generated with the single Rector
rule in `patches/rector-vendor-nullable.php`. They apply to
`sensio/framework-extra-bundle` 6.2.10 and
`klapaudius/oauth-server-bundle` 4.0.8. Vaimo Composer Patches applies them on
install, including `--no-dev --no-scripts`. As with any Composer plugin,
`--no-plugins` disables patching.

The OAuth bundle also receives a minimal patch because its 4.0.8 token model
requires every token to have a client, while SUPLA Cloud supports personal
access tokens whose `client_id` is NULL. Making the model property and getter
nullable allows Doctrine to hydrate those existing rows without changing the
schema or assigning a client. `AccessToken` preserves this nullable type in its
entity mapping; refresh tokens continue to require a client. The
`AccessTokenTest::testConstructorInitializesClientToNull` regression test
ensures a newly created token also preserves the nullable-client contract.
`OAuthControllerIntegrationTest` additionally covers creation, persistence,
reload and authentication of both new and pre-existing personal tokens.

To regenerate a patch after updating a dependency, work on two copies of the
unmodified package outside `vendor/`, for example:

```sh
cp -a /path/to/unmodified/package /tmp/opencode/package-original
cp -a /tmp/opencode/package-original /tmp/opencode/package-modified
vendor/bin/rector process /tmp/opencode/package-modified --config patches/rector-vendor-nullable.php
git diff --no-index --src-prefix=a/ --dst-prefix=b/ /tmp/opencode/package-original /tmp/opencode/package-modified
```

Save the diff under `patches/`, adjusting its paths to be relative to the
package root (`a/` and `b/`). Review it before updating the configured patch.
A patch that no longer applies must be updated or removed; do not silently
skip it.
