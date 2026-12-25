# CubiomesGenerator

PocketMine-MP 5.x world generator plugin backed by the `ext-cubiomes` PHP extension.
The server must have `ext-cubiomes` and `ext-chunkutils2` enabled.

## Plugin tests

The CLI test needs PocketMine-MP source (`PM_SRC`) and the native extension loaded:

```bash
PM_SRC=/path/to/PocketMine-MP php -d extension=/path/to/cubiomes.so tests/test_plugin.php [structures-directory]
```

The real-server test builds the plugin and probe PHARs, then launches PocketMine-MP:

```bash
tests/server/run.sh /path/to/php /path/to/PocketMine-MP.phar [work-directory]
```

Set `CB_PHP_ARGS` to override the default `-n` PHP arguments. Set `CB_STRUCTURES` to a directory of downloaded structure templates to include the structure checks.

## License

This project is licensed under the CSSM Unlimited License v2.0 (CSSM-ULv2). Please note that this is a custom license. See the [LICENSE](LICENSE) file for details.
