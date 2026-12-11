<?php

namespace App\Http\Controllers;

use App\BankBackup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BankBackupController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('BankBackup');
    }

    public function download(BankBackup $backup): StreamedResponse
    {
        $contents = json_encode([
            'format' => 'seminary_exam_question_bank', 'version' => 1, 'topics' => $backup->snapshot(),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

        return response()->streamDownload(fn () => print ($contents),
            'seminary-ngan-hang-'.now('Asia/Bangkok')->format('Y-m-d-His').'.json',
            ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function preview(Request $request, BankBackup $backup): JsonResponse
    {
        $options = $this->options($request);
        $plan = $backup->plan($backup->read($options['file']), $options['separate'], $options['keep'], $request->session()->getId());

        return response()->json([
            'token' => $plan['token'],
            'topics' => array_map(function (array $row): array {
                $row['count'] = count($row['insert']);
                unset($row['insert']);

                return $row;
            }, $plan['rows']),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, BankBackup $backup): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'size:64']])['token'];
        $options = $this->options($request);

        return response()->json($backup->apply($backup->read($options['file']), $options['separate'], $options['keep'], $request->session()->getId(), $token));
    }

    private function options(Request $request): array
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'separate' => ['sometimes', 'array', 'list'],
            'separate.*' => ['integer', 'distinct', 'min:0'],
            'keep' => ['sometimes', 'array', 'list'],
            'keep.*' => ['string', 'distinct', 'regex:/^\d+\.\d+$/D'],
        ]);

        return [
            'file' => $data['file'],
            'separate' => array_map('intval', $data['separate'] ?? []),
            'keep' => $data['keep'] ?? [],
        ];
    }
}
