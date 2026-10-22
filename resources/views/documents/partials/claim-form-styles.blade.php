    @page {
        margin: 13mm 16mm;
    }

    @if ($data->density === 'compact')
    @page {
        margin: 9mm 16mm;
    }
    @endif

    body {
        font-family: 'Times New Roman', Times, serif;
        font-size: 10pt;
        color: #000;
        line-height: 1.25;
    }

    p {
        margin: 0;
    }

    table.header-row {
        width: 100%;
        border-collapse: collapse;
    }

    table.header-row td {
        vertical-align: top;
        border: none;
        padding: 0;
    }

    td.header-bank,
    td.header-qr {
        width: 33%;
    }

    td.header-qr {
        text-align: right;
    }

    img.qr {
        width: 19mm;
        height: 19mm;
    }

    .qr-caption {
        font-size: 9pt;
        color: #444;
    }

    .system-note {
        text-align: center;
        font-size: 9pt;
        font-style: italic;
        color: #444;
        margin: 0 0 4px;
    }

    td.header-crest {
        text-align: center;
    }

    .letterhead {
        text-align: center;
        margin: 2px 0 6px;
    }

    img.crest {
        /* Both set from the image's real proportions (1651 x 1646), so it is never squeezed. */
        width: 100px;
        height: 100px;
        margin: 0 auto;
        display: block;
    }

    .letterhead .form-title {
        font-size: 12pt;
        font-weight: bold;
        margin-top: 2px;
        text-decoration: underline;
    }

    .field-line {
        margin: 3px 0;
    }

    .field-label {
        font-weight: bold;
    }

    .note {
        font-size: 9pt;
        font-style: italic;
        margin: 2px 0 4px 20px;
    }

    .section {
        margin: 4px 0;
    }

    .section-heading {
        font-weight: bold;
        margin-bottom: 3px;
    }

    table.grid {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4px;
    }

    table.grid th,
    table.grid td {
        border: 1px solid #000;
        padding: 2px 5px;
        font-size: 9.5pt;
        vertical-align: top;
    }

    table.courses th {
        background: #eee;
        text-align: left;
        width: 140px;
    }

    table.week-grid th {
        background: #eee;
        text-align: center;
    }

    table.week-grid td {
        text-align: center;
        width: 10%;
    }

    table.week-grid td.date-cell {
        text-align: left;
    }

    /* Two weeks per row; a row (so each week) never splits across pages. */
    table.week-layout {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4px;
    }

    table.week-layout > tr,
    table.week-layout tr {
        page-break-inside: avoid;
    }

    table.week-layout td.left,
    table.week-layout td.right {
        width: 50%;
        vertical-align: top;
        border: none;
        padding: 0 0 6px 0;
    }

    table.week-layout td.left {
        padding-right: 4px;
    }

    table.week-layout td.right {
        padding-left: 4px;
    }

    .closing {
        page-break-inside: avoid;
    }

    .week-block {
        margin-top: 4px;
        page-break-inside: avoid;
    }

    table.grid tr {
        page-break-inside: avoid;
    }

    .odel-block,
    .override-block {
        page-break-inside: avoid;
    }

    .override-heading {
        margin-top: 12px;
    }

    table.override-grid th {
        background: #eee;
        text-align: left;
    }

    table.override-grid td:nth-child(3) {
        text-align: center;
        white-space: nowrap;
    }

    .odel-heading {
        margin-top: 12px;
    }

    table.odel-grid th {
        background: #eee;
        text-align: left;
    }

    table.odel-grid td:last-child,
    table.odel-grid th:last-child {
        text-align: center;
        white-space: nowrap;
    }

    .duty-row td.date-cell {
        font-weight: bold;
    }

    /* The scripts note under a marking line's hours: smaller, so the hours
       figure Finance reads first stays the prominent part of the cell. */
    .cell-note {
        font-size: 8pt;
        font-weight: normal;
    }

    .divider {
        border: none;
        border-top: 1px solid #000;
        margin: 3px 0;
    }

    .signature-block {
        margin-top: 8px;
        page-break-inside: avoid;
    }

    .approval-section {
        page-break-inside: avoid;
    }

    .signature-image {
        height: 30px;
        max-width: 140px;
        display: block;
        margin-bottom: 4px;
    }

    .signature-name {
        font-weight: bold;
        margin: 2px 0 1px;
    }

    .signature-meta {
        font-size: 9pt;
        color: #333;
        margin: 0 10px 0 0;
        display: inline;
    }

    .empty-note {
        font-size: 10pt;
        font-style: italic;
        color: #555;
    }

    .approval-comment {
        font-size: 10pt;
        font-style: italic;
        margin-top: 3px;
    }

    .stamp-banner {
        border: 2px solid #444;
        color: #333;
        text-align: center;
        font-weight: bold;
        font-size: 12pt;
        letter-spacing: 0.5px;
        padding: 3px;
        margin: 0 0 6px;
    }

    .stamp-banner.rejected {
        border-color: #b91c1c;
        color: #b91c1c;
    }

    /* Density tiers, chosen from how many rows the form carries. The
       content always flows from the top; nothing is spaced to fill the
       page, and nothing goes below 9pt. */
    body.density-comfortable table.grid th,
    body.density-comfortable table.grid td {
        padding: 3px 6px;
    }

    body.density-comfortable .section {
        margin: 6px 0;
    }

    body.density-comfortable .signature-block {
        margin-top: 10px;
    }

    body.density-compact {
        font-size: 9.5pt;
        line-height: 1.2;
    }

    body.density-compact table.grid th,
    body.density-compact table.grid td {
        padding: 0.5px 4px;
        font-size: 9pt;
    }

    body.density-compact table.week-layout td.left,
    body.density-compact table.week-layout td.right {
        padding-bottom: 3px;
    }

    body.density-compact .stamp-banner {
        padding: 2px;
        margin: 0 0 3px;
    }

    body.density-compact .field-line {
        margin: 2px 0;
    }

    body.density-compact .section {
        margin: 3px 0;
    }

    body.density-compact img.crest {
        width: 84px;
        height: 84px;
    }

    body.density-compact img.qr {
        width: 17mm;
        height: 17mm;
    }

    body.density-compact .divider {
        margin: 2px 0;
    }

