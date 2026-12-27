_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# Hooks

The filters and actions the plugin fires.

## lexbunker_is_front

Filter. Filters whether LexBunker is the site's front page.

- `bool $is_front`: True on the front page.

Fired in `includes/explorer.php`:

```php
apply_filters( 'lexbunker_is_front', is_front_page() || is_home() )
```

## lexbunker_import_box

Filter. Filters how long one request from the file explorer reads a folder's papers before it answers.

- `float $seconds`: Seconds; a paper begun is kept, so at least one is gone through, and scanned pages are read by OCR only while the seconds last.

Fired in `includes/explorer.php`:

```php
apply_filters( 'lexbunker_import_box', LEXBUNKER_IMPORT_BOX )
```

## lexbunker_login_item_facts

Filter. Filters the facts a login item is built from. A test gives made-up
facts, with folders of its own in place of ~/Library.

- `array|null $facts`: As lexbunker_login_item_found() gives them; null where none is offered.

Fired in `includes/login-item.php`:

```php
apply_filters( 'lexbunker_login_item_facts', lexbunker_login_item_found( lexbunker_login_item_seen() ) )
```

## lexbunker_login_item_runner

Filter. Filters what runs launchctl, plutil and sysctl for the login item. A
test answers in their place, so no check ever reaches this Mac's own.

- `callable|null $runner`: Given the arguments, returns `code` and `out`; null to run them.

Fired in `includes/login-item.php`:

```php
apply_filters( 'lexbunker_login_item_runner', null )
```

## lexbunker_login_item_places

Filter. Filters where the command line looks for login items. A test gives a
folder of its own in place of ~/Library/LaunchAgents.

- `array{uid: int, agents: string} $places`: The user and the folder; the folder is '' where this is not a Mac.

Fired in `includes/login-item.php`:

```php
apply_filters( 'lexbunker_login_item_places', array( 'uid' => $seen['uid'], 'agents' => 'Darwin' !== $seen['os'] || '' === $seen['home'] ? '' : rtrim( $seen['home'], '/' ) . '/Library/LaunchAgents', ) )
```

## lexbunker_mail_store

Filter. Filters where Apple Mail's store is. A test points it at a made-up store; a person whose mail lives on another disk points it there.

- `string $folder`: The folder that holds `MailData/Envelope Index`; '' to look in the usual place.

Fired in `includes/mail-store.php`:

```php
apply_filters( 'lexbunker_mail_store', defined( 'LEXBUNKER_MAIL_STORE' ) ? (string) LEXBUNKER_MAIL_STORE : '' )
```

## lexbunker_mail_zone

Filter. Filters the clock mail is dated by.

- `DateTimeZone $zone`: The timezone a message's day is told in.

Fired in `includes/mail-store.php`:

```php
apply_filters( 'lexbunker_mail_zone', $zone )
```

## lexbunker_mail_folder

Filter. Filters where chosen mail is kept. A site whose uploads a web server sends without asking WordPress can put it outside the web's reach.

- `string $folder`: The folder's full path.

Fired in `includes/mail.php`:

```php
apply_filters( 'lexbunker_mail_folder', wp_upload_dir( null, false )['basedir'] . '/lexbunker-mail-' . $key )
```

## lexbunker_check_for_updates

Filter. Whether the Plugins screen may ask GitHub for the newest release.

- `bool $on`: True unless the site turned the check off.

Fired in `includes/updates.php`:

```php
apply_filters( 'lexbunker_check_for_updates', true )
```

