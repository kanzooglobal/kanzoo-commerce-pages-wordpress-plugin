# Assets

This directory is reserved for binary assets shipped with the plugin.

Icons are **not** stored here: every icon is an original single-colour SVG drawn for this
plugin and emitted inline by `kcp_icon()` in `includes/functions.php`. Inlining keeps them
themeable through `currentColor`, avoids extra HTTP requests, and means no sprite sheet has to
be kept in sync.

Merchant supplied images (the checkout logo and background) are never stored here either —
they are chosen through the WordPress media library and referenced by attachment id.
