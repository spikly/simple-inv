<?php

// Yards are understood when typed, but 72in shows as 6ft rather than 2yd.
return unitScaleFormat(
    'Imperial length (in, ft, mi)',
    ['in' => 1, 'ft' => 12, 'mi' => 63360],
    ['yd' => 36, '"' => 1, "'" => 12]
);
