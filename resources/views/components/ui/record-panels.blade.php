@props(['entity', 'record'])

{{--
    অন্য মডিউলের প্যানেল এই রেকর্ডের পাতায় ([[PanelRegistry]]) — পাতা কেবল নিজের জিনিসের নাম দেয়, কোন মডিউল কী আঁকে জানে না।
    কেউ কিছু না দিলে কিছুই আঁকা হয় না।
--}}
@foreach (app(\App\Core\Panels\PanelRegistry::class)->forRecord($entity, $record) as $panel)
    {!! $panel->render() !!}
@endforeach
