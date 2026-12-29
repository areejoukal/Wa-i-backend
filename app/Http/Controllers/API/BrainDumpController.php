<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\BrainDump;

class BrainDumpController extends Controller
{
    /**
     * Get all brain dump entries for the authenticated user
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $user = Auth::user();
            
            $query = BrainDump::where('user_id', $user->id);

            if ($request->has('is_cleared')) {
                $query->where('is_cleared', $request->boolean('is_cleared'));
            }
            
            $entries = $query->orderBy('created_at', 'desc')->get();

            return response()->json([
                'success' => true,
                'data' => $entries,
                'meta' => [
                    'total' => $entries->count(),
                    'cleared' => $entries->where('is_cleared', true)->count(),
                    'active' => $entries->where('is_cleared', false)->count()
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب صندوق الإفراغ العقلي',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get only active (not cleared) brain dump entries
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getActive(Request $request)
    {
        try {
            $user = Auth::user();
            
            $entries = BrainDump::where('user_id', $user->id)
                ->where('is_cleared', false)
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $entries,
                'meta' => [
                    'total' => $entries->count()
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب الإدخالات النشطة',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Store a new brain dump entry
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        try {
            $request->validate([
                'content' => 'required|string|min:1',
            ]);

            $entry = BrainDump::create([
                'user_id' => Auth::id(),
                'content' => $request->content,
                'is_cleared' => false,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم إضافة الإدخال بنجاح ',
                'data' => $entry
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في إضافة الإدخال',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Delete a brain dump entry
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(int $id)
    {
        try {
            $entry = BrainDump::where('user_id', Auth::id())->findOrFail($id);
            $entry->delete();

            return response()->json([
                'success' => true,
                'message' => 'تم حذف الإدخال بنجاح'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في حذف الإدخال',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Mark entry as cleared
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function markAsCleared(int $id)
    {
        try {
            $entry = BrainDump::where('user_id', Auth::id())->findOrFail($id);
            $entry->is_cleared = true;
            $entry->save();

            return response()->json([
                'success' => true,
                'message' => 'تم تفريغ الإدخال بنجاح ',
                'data' => $entry
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تفريغ الإدخال',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Restore a cleared entry
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore(int $id)
    {
        try {
            $entry = BrainDump::where('user_id', Auth::id())->findOrFail($id);
            $entry->is_cleared = false;
            $entry->save();

            return response()->json([
                'success' => true,
                'message' => 'تم استعادة الإدخال بنجاح ',
                'data' => $entry
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في استعادة الإدخال',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
}