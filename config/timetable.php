<?php

return [

    /*
    | How long a lecturer's cached class-timetable sessions are served, by how
    | far their semester has got (minutes). The settling stage runs until
    | `settling_days` after the semester starts; a claim or a manual refresh
    | always fetches live regardless.
    */
    'cache_ttl_minutes' => [
        'settling' => 1440,
        'running' => 10080,
        'ended' => 43200,
    ],

    'settling_days' => 21,

];
