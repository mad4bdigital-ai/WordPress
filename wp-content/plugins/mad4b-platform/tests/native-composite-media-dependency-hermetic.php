<?php
/** Run the complete composite media fixture against the native owner, not MU. */
$argv[]='--native';
require dirname(__DIR__,4).'/tests/composite-media-integrity-gallery-contract.php';
