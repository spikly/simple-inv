<?php

// Decimal, as drives and cards are sold: 1GB is 1,000MB.
return unitScaleFormat(
    'Data size (B, KB, MB, GB, TB)',
    ['B' => 1, 'KB' => 1e3, 'MB' => 1e6, 'GB' => 1e9, 'TB' => 1e12],
    ['kB' => 1e3]
);
