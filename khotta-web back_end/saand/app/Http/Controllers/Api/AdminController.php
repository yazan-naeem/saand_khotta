<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\Article;
use App\Models\Category;
use App\Models\Report;
use App\Models\Quiz;
use App\Models\Question;
use App\Models\QuizResult;

class AdminController extends Controller
{
    // ================= 1. الإحصائيات العامة =================
    public function stats()
    {
        return response()->json([
            'status' => 'success',
            'data' => [
                'usersCount' => User::count(),
                'articlesCount' => Article::count(),
                'categoriesCount' => Category::count(),
                'quizzesCount' => Quiz::count(),
                'pendingReportsCount' => Report::where('status', 'pending')->count(),
            ]
        ]);
    }

    // ================= 2. إدارة المستخدمين =================
    public function users(Request $request)
    {
        $query = User::withCount(['quizResults', 'bookmarkedArticles']);

        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->has('role') && $request->role !== 'all') {
            $query->where('role', $request->role);
        }

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $users = $query->latest()->get()->map(function ($u) {
            return [
                'id' => $u->id,
                'fullName' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'role' => $u->role,
                'status' => $u->status,
                'avatar' => $u->avatar,
                'createdAt' => $u->created_at->format('Y-m-d'),
                'quizzesCount' => $u->quiz_results_count ?? 0,
                'bookmarksCount' => $u->bookmarked_articles_count ?? 0,
            ];
        });

        return response()->json(['status' => 'success', 'data' => $users]);
    }

    public function showUser($id)
    {
        $user = User::with(['quizResults.quiz:id,title', 'bookmarkedArticles:id,title,slug'])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $user->id,
                'fullName' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status,
                'avatar' => $user->avatar,
                'createdAt' => $user->created_at->format('Y-m-d H:i'),
                'quizzes' => $user->quizResults->map(function ($q) {
                    return [
                        'quizTitle' => $q->quiz ? $q->quiz->title : 'اختبار محذوف',
                        'score' => $q->score . ' / ' . $q->total,
                        'percentage' => $q->percentage . '%',
                        'date' => $q->created_at->format('Y-m-d'),
                    ];
                }),
                'bookmarks' => $user->bookmarkedArticles->map(function ($b) {
                    return [
                        'id' => $b->id,
                        'title' => $b->title,
                        'slug' => $b->slug,
                    ];
                }),
            ]
        ]);
    }

    public function updateUser(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'fullName' => 'required|string|max:255',
            'username' => 'required|string|max:50|unique:users,username,' . $user->id,
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'role' => 'required|in:super_admin,admin,editor,moderator,user',
            'status' => 'required|in:active,suspended',
        ]);

        $user->name = $validated['fullName'];
        $user->username = $validated['username'];
        $user->email = strtolower($validated['email']);
        $user->role = $validated['role'];
        $user->status = $validated['status'];

        if (!empty($request->password)) {
            $user->password = Hash::make($request->password);
        }

        $user->save();

        return response()->json(['status' => 'success', 'message' => 'تم تحديث بيانات المستخدم بنجاح']);
    }

    public function updateUserRole(Request $request, $id)
    {
        $request->validate(['role' => 'required|in:super_admin,admin,editor,moderator,user']);
        $user = User::findOrFail($id);
        $user->role = $request->role;
        $user->save();

        return response()->json(['status' => 'success', 'message' => 'تم تحديث رتبة المستخدم بنجاح']);
    }

    public function toggleUserStatus($id)
    {
        $user = User::findOrFail($id);
        $user->status = $user->status === 'active' ? 'suspended' : 'active';
        $user->save();

        return response()->json([
            'status' => 'success',
            'statusText' => $user->status,
            'message' => 'تم تغيير حالة الحساب بنجاح'
        ]);
    }

    public function deleteUser($id)
    {
        $user = User::findOrFail($id);
        $user->delete();

        return response()->json(['status' => 'success', 'message' => 'تم حذف المستخدم بنجاح']);
    }

    // ================= 3. إدارة المقالات =================
    public function storeArticle(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'categoryId' => 'required|exists:categories,id',
            'description' => 'required|string',
            'content' => 'required|string',
            'readTime' => 'nullable|string',
            'image' => 'nullable|string',
            'status' => 'nullable|in:published,draft',
        ]);

        $article = Article::create([
            'title' => $validated['title'],
            'slug' => Str::slug($validated['title']) . '-' . rand(100, 999),
            'category_id' => $validated['categoryId'],
            'user_id' => $request->user()->id,
            'author_name' => $request->user()->name,
            'description' => $validated['description'],
            'content' => $validated['content'],
            'read_time' => $validated['readTime'] ?? '4 دقائق',
            'image' => $validated['image'] ?? 'https://images.unsplash.com/photo-1550751827-4bd374c3f58b?w=800&auto=format&fit=crop',
            'status' => $validated['status'] ?? 'published',
            'published_at' => now()->format('Y-m-d'),
        ]);

        return response()->json(['status' => 'success', 'message' => 'تم نشر المقال بنجاح', 'data' => $article], 201);
    }

    public function deleteArticle($id)
    {
        $article = Article::findOrFail($id);
        $article->delete();

        return response()->json(['status' => 'success', 'message' => 'تم حذف المقال بنجاح']);
    }

    // ================= 4. إدارة الاختبارات والأسئلة (المرحلة 5) =================

    // جلب كافة الاختبارات للإدارة مع عدد الأسئلة والتقديمات
    public function adminQuizzes()
    {
        $quizzes = Quiz::withCount(['questions', 'results'])->latest()->get()->map(function ($q) {
            return [
                'id' => $q->id,
                'title' => $q->title,
                'description' => $q->description,
                'difficulty' => $q->difficulty,
                'timeEstimate' => $q->time_estimate,
                'status' => $q->status,
                'questionsCount' => $q->questions_count,
                'submissionsCount' => $q->results_count,
            ];
        });

        return response()->json(['status' => 'success', 'data' => $quizzes]);
    }

    // إنشاء اختبار جديد
    public function storeQuiz(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'difficulty' => 'required|in:سهل,متوسط,صعب',
            'time_estimate' => 'required|string',
            'status' => 'required|in:published,draft',
        ]);

        $quiz = Quiz::create($validated);

        return response()->json(['status' => 'success', 'message' => 'تم إنشاء الاختبار بنجاح', 'data' => $quiz], 201);
    }

    // تعديل اختبار
    public function updateQuiz(Request $request, $id)
    {
        $quiz = Quiz::findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'difficulty' => 'required|in:سهل,متوسط,صعب',
            'time_estimate' => 'required|string',
            'status' => 'required|in:published,draft',
        ]);

        $quiz->update($validated);

        return response()->json(['status' => 'success', 'message' => 'تم تحديث الاختبار بنجاح', 'data' => $quiz]);
    }

    // حذف اختبار بالكامل
    public function deleteQuiz($id)
    {
        $quiz = Quiz::findOrFail($id);
        $quiz->delete();

        return response()->json(['status' => 'success', 'message' => 'تم حذف الاختبار وكافة أسئلته ونتائجه بنجاح']);
    }

    // جلب أسئلة اختبار محدد
    public function quizQuestions($quizId)
    {
        $questions = Question::where('quiz_id', $quizId)->get()->map(function ($q) {
            return [
                'id' => $q->id,
                'questionText' => $q->question_text,
                'options' => $q->options,
                'correctAnswer' => $q->correct_answer,
                'explanation' => $q->explanation,
            ];
        });

        return response()->json(['status' => 'success', 'data' => $questions]);
    }

    // إضافة سؤال جديد لاختبار
    public function storeQuestion(Request $request, $quizId)
    {
        $quiz = Quiz::findOrFail($quizId);

        $validated = $request->validate([
            'questionText' => 'required|string',
            'options' => 'required|array|min:2|max:4',
            'correctAnswer' => 'required|integer|min:0|max:3',
            'explanation' => 'nullable|string',
        ]);

        $question = $quiz->questions()->create([
            'question_text' => $validated['questionText'],
            'options' => $validated['options'],
            'correct_answer' => $validated['correctAnswer'],
            'explanation' => $validated['explanation'] ?? '',
        ]);

        return response()->json(['status' => 'success', 'message' => 'تمت إضافة السؤال بنجاح', 'data' => $question], 201);
    }

    // حذف سؤال
    public function deleteQuestion($id)
    {
        $question = Question::findOrFail($id);
        $question->delete();

        return response()->json(['status' => 'success', 'message' => 'تم حذف السؤال بنجاح']);
    }

    // تحليلات نتائج الاختبارات ومعدلات الأداء
    public function quizAnalytics()
    {
        $totalSubmissions = QuizResult::count();
        $avgScore = round(QuizResult::avg('percentage') ?? 0);
        $passedCount = QuizResult::where('percentage', '>=', 60)->count();
        $passRate = $totalSubmissions > 0 ? round(($passedCount / $totalSubmissions) * 100) : 0;

        $recentResults = QuizResult::with(['user:id,name,username', 'quiz:id,title'])
            ->latest()
            ->take(15)
            ->get()
            ->map(function ($r) {
                return [
                    'id' => $r->id,
                    'userName' => $r->user ? $r->user->name : 'مستخدم محذوف',
                    'userHandle' => $r->user ? $r->user->username : 'unknown',
                    'quizTitle' => $r->quiz ? $r->quiz->title : 'اختبار محذوف',
                    'score' => $r->score . ' / ' . $r->total,
                    'percentage' => $r->percentage,
                    'completedAt' => $r->created_at->format('Y-m-d H:i'),
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => [
                'totalSubmissions' => $totalSubmissions,
                'avgScore' => $avgScore,
                'passRate' => $passRate,
                'recentResults' => $recentResults,
            ]
        ]);
    }

    // ================= 5. إدارة البلاغات =================
    public function reports()
    {
        $reports = Report::latest()->get();
        return response()->json(['status' => 'success', 'data' => $reports]);
    }

    public function dismissReport($id)
    {
        $report = Report::findOrFail($id);
        $report->status = 'reviewed';
        $report->save();

        return response()->json(['status' => 'success', 'message' => 'تم إغلاق البلاغ بنجاح']);
    }
}
