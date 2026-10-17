{{-- Plain CSS shared by the page and the PDF; dompdf has no flex, grid or Tailwind. --}}
<style>
    .report { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2937; }
    .report h2 { font-size: 13px; color: #1c1669; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #d1d5db; }
    .report p.note { color: #6b7280; margin: 4px 0 0; }
    .report table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .report th { text-align: left; background: #eef1f8; color: #374151; font-weight: bold; padding: 5px 6px; border: 1px solid #d1d5db; }
    .report td { padding: 4px 6px; border: 1px solid #e5e7eb; vertical-align: top; }
    .report .num { text-align: right; white-space: nowrap; }
    .report table.figures td.label { width: 60%; background: #f9fafb; }
    .report table.figures td.value { font-weight: bold; text-align: right; }
    .report tr.total td { font-weight: bold; background: #f3f4f6; }
</style>
