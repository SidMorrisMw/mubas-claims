<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
@include('documents.partials.claim-form-styles')
</style>
</head>
<body class="density-{{ $data->density }}">
@include('documents.partials.claim-form-body', ['data' => $data])
</body>
</html>
