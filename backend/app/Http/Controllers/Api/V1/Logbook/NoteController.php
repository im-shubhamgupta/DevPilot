<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Logbook;

use App\Actions\Logbook\CreateNote;
use App\Actions\Logbook\DeleteNote;
use App\Actions\Logbook\MoveNote;
use App\Actions\Logbook\ReadNote;
use App\Actions\Logbook\UpdateNote;
use App\Exceptions\LogbookException;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Logbook\MoveRequest;
use App\Http\Requests\V1\Logbook\StoreNoteRequest;
use App\Http\Requests\V1\Logbook\UpdateNoteRequest;
use App\Http\Resources\V1\NoteResource;
use App\Models\LogbookNote;
use App\Models\Project;
use App\Services\Logbook\MarkdownParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class NoteController extends Controller
{
    public function store(StoreNoteRequest $request, Project $project, CreateNote $action): JsonResponse
    {
        $content = (string) $request->validated('content');
        $note = $action->handle($project, $request->validated('path'), $content);

        return (new NoteResource($note))->withContent($content)->response()->setStatusCode(201);
    }

    public function show(Project $project, LogbookNote $logbookNote, ReadNote $action): NoteResource
    {
        ['note' => $note, 'content' => $content] = $action->handle($logbookNote);

        return (new NoteResource($note))->withContent($content);
    }

    public function update(UpdateNoteRequest $request, Project $project, LogbookNote $logbookNote, UpdateNote $action): NoteResource
    {
        $note = $action->handle($logbookNote, (string) $request->validated('content'), $request->validated('base_hash'));

        return new NoteResource($note);
    }

    public function move(MoveRequest $request, Project $project, LogbookNote $logbookNote, MoveNote $action): NoteResource
    {
        return new NoteResource($action->handle($logbookNote, $request->validated('path')));
    }

    public function destroy(Project $project, LogbookNote $logbookNote, DeleteNote $action): Response
    {
        $action->handle($logbookNote);

        return response()->noContent();
    }

    /**
     * Notes that contain a [[link]] to this note (by title or by full path).
     */
    public function backlinks(Project $project, LogbookNote $logbookNote): AnonymousResourceCollection
    {
        $notes = $project->logbookNotes()
            ->whereKeyNot($logbookNote->getKey())
            ->whereIn('id', fn ($q) => $q->select('note_id')->from('logbook_links')
                ->where('project_id', $project->getKey())
                ->whereIn('target_key', [$logbookNote->title_key, $logbookNote->path_key]))
            ->orderBy('title')
            ->limit((int) config('logbook.max_results'))
            ->get();

        return NoteResource::collection($notes);
    }

    /**
     * Find the note a [[target]] points to. Title matches prefer the note closest to the vault root.
     *
     * @throws LogbookException NOT_FOUND when no note matches (the UI then offers to create it).
     */
    public function resolve(Request $request, Project $project): NoteResource
    {
        $key = MarkdownParser::linkKey((string) $request->validate(['target' => ['required', 'string', 'max:500']])['target']);
        $column = str_contains($key, '/') ? 'path_key' : 'title_key';

        $note = $key === '' ? null : $project->logbookNotes()
            ->where($column, $key)
            ->orderByRaw('LENGTH(path)')
            ->first();

        if ($note === null) {
            throw LogbookException::notFound('This note');
        }

        return new NoteResource($note);
    }
}
