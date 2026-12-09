<input data-hashtags name="title" value="{{ old('title', $upload?->title) }}" maxlength="200" placeholder="{{ $upload ? 'Title' : 'Title (defaults to the filename)' }}" aria-label="Title" @required($upload) class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm sm:col-span-2">
<input name="category" value="{{ old('category', $upload?->category) }}" maxlength="50" list="categories" placeholder="Category" aria-label="Category" class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm">
<datalist id="categories">@foreach($categories as $name)<option value="{{ $name }}">@endforeach</datalist>
<input name="tags" value="{{ old('tags', $upload?->tagList()) }}" maxlength="300" placeholder="Tags, comma separated" aria-label="Tags" class="w-full min-w-0 rounded-md border border-zinc-700 px-3 py-1.5 text-sm sm:col-span-2">
<textarea data-hashtags name="description" rows="2" maxlength="2000" placeholder="Description (optional)" aria-label="Description" class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm sm:col-span-2">{{ old('description', $upload?->description) }}</textarea>
@if($errors->any())<p class="text-sm text-red-400 sm:col-span-2">{{ $errors->first() }}</p>@endif
