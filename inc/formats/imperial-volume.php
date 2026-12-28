<?php

// UK measures: 20 fl oz to the pint, so 1 gal is 160 fl oz (a US pint is 16).
return unitScaleFormat(
    'Imperial volume (fl oz, pt, gal)',
    ['fl oz' => 1, 'pt' => 20, 'gal' => 160],
    ['floz' => 1, 'qt' => 40]
);
