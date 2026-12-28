<?php

// No cm, as is usual in engineering, though "2cm" is still understood.
return unitScaleFormat(
    'Metric length (µm, mm, m, km)',
    ['µm' => 0.001, 'mm' => 1, 'm' => 1000, 'km' => 1000000],
    ['um' => 0.001, 'cm' => 10]
);
