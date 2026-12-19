<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Models\Upload;
use App\Services\Library;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LibraryController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->value());
        $category = $request->string('category')->value();
        $tag = $request->string('tag')->value();

        return view('library.index', [
            'search' => $search,
            'activeCategory' => $category,
            'activeTag' => $tag,
            'categories' => Upload::categories(),
            'tags' => Tag::whereHas('uploads')->orderBy('name')->get(),
            'uploads' => Upload::with('tags')->inLibrary()->matching($search)->withTag($tag)
                ->when($category !== '', fn ($query) => $query->where('category', $category))
                ->latest()->latest('id')->paginate(50)->withQueryString(),
        ]);
    }

    public function store(Request $request, Library $library): RedirectResponse
    {
        $data = $request->validate(['file' => Library::fileRules(), 'tags' => ['nullable', 'string', 'max:300']] + Library::detailRules());

        $library->store($request->user(), $request->file('file'), $data);

        return redirect()->route('library.index');
    }

    public function edit(Upload $upload): View
    {
        return view('library.edit', ['upload' => $upload, 'categories' => Upload::categories()]);
    }

    public function update(Request $request, Upload $upload): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'tags' => ['nullable', 'string', 'max:300']] + Library::detailRules());

        $current = array_key_exists('tags', $data) ? $data['tags'] : $upload->tags()->pluck('name')->all();
        [$data, $tags] = Tag::liftHashtags($data, ['title', 'description'], $current);

        $upload->update(Arr::except($data, 'tags'));
        $upload->syncTagNames($tags);

        return redirect()->route('library.index');
    }

    public function download(Request $request, Upload $upload, Library $library): Response|StreamedResponse
    {
        return $library->convertedResponse($upload, $request->query('format'), $request->integer('width') ?: null, $request->boolean('inline'));
    }

    public function share(Upload $upload): RedirectResponse
    {
        $upload->startSharing();

        return redirect()->route('library.edit', $upload);
    }

    public function unshare(Upload $upload): RedirectResponse
    {
        $upload->stopSharing();

        return redirect()->route('library.edit', $upload);
    }

    public function destroy(Upload $upload, Library $library): RedirectResponse
    {
        $library->delete($upload);

        return redirect()->route('library.index');
    }
}
