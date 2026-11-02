{{-- Plain CSS shared by the page and the PDF; dompdf has no flex, grid or Tailwind. --}}
<style>
    .report { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2937; }
    .report h2 { font-size: 13px; color: #1c1669; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #d1d5db; page-break-after: avoid; }
    .report p.note { color: #6b7280; margin: 4px 0 0; }
    .report table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .report th { text-align: left; background: #eef1f8; color: #374151; font-weight: bold; padding: 5px 6px; border: 1px solid #d1d5db; }
    .report td { padding: 4px 6px; border: 1px solid #e5e7eb; vertical-align: top; }
    .report .num { text-align: right; white-space: nowrap; }
    .report table.figures td.label { width: 60%; background: #f9fafb; }
    .report table.figures td.value { font-weight: bold; text-align: right; }
    .report tr.total td { font-weight: bold; background: #f3f4f6; }

    /* Bars: tables and inline sizes only, so the page and the PDF match. One navy; amber only for a warning bar. */
    .report .rb-wrap { margin: 6px 0 10px; }
    .report .rb-caption { font-size: 10px; color: #6b7280; margin: 0 0 3px; }
    .report table.rb { width: 100%; border-collapse: collapse; margin-top: 2px; }
    .report table.rb td { border: 0; padding: 2px 4px; vertical-align: middle; }
    .report table.rb-bars td.rb-label { width: 28%; }
    .report table.rb-bars td.rb-track { width: 47%; border-left: 1px solid #9ca3af; }
    .report table.rb-bars td.rb-val { width: 25%; text-align: right; white-space: nowrap; font-weight: bold; }
    .report .rb-bar { background: #1c1669; height: 10px; }
    .report .rb-bar.warn { background: #b45309; }
    .report table.rb-columns td { text-align: center; }
    .report table.rb-columns td.rb-cval { font-size: 9px; font-weight: bold; vertical-align: bottom; }
    .report table.rb-columns td.rb-ccell { vertical-align: bottom; border-bottom: 1px solid #9ca3af; }
    .report table.rb-columns .rb-bar { width: 60%; margin: 0 auto; }
    .report table.rb-columns td.rb-clabel { font-size: 9px; color: #374151; }
    .report p.rb-empty { margin: 6px 0; }

    /* A heading, its chart and its table stay together on one page (PDF); a long list may split but never strands its heading. */
    .report .keep { page-break-inside: avoid; }
    .report thead { display: table-header-group; }
    .report tr { page-break-inside: avoid; }
    .report .attention { border: 1px solid #fcd34d; border-left: 4px solid #b45309; background: #fffbeb; padding: 6px 10px; margin: 6px 0 0; }
    .report .attention p { margin: 2px 0; color: #1f2937; }
    .report .attention p.attention-title { font-weight: bold; color: #92400e; }
    .report .chg { display: block; font-weight: normal; font-size: 10px; color: #6b7280; }
</style>
