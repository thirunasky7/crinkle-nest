<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class AdminController extends Controller
{
    /* ---------- Auth ---------- */

    public function showLogin()
    {
        if (Auth::check() && Auth::user()->is_admin) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required']);
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'Invalid email or password.']);
        }
        if (! Auth::user()->is_admin) {
            Auth::logout();

            return back()->withErrors(['email' => 'This account does not have admin access.']);
        }
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    /* ---------- Dashboard ---------- */

    public function dashboard()
    {
        return view('admin.dashboard', [
            'stats' => [
                'orders_today' => Order::whereDate('created_at', today())->count(),
                'active_orders' => Order::whereIn('status', Order::ACTIVE_STATUSES)->count(),
                'revenue_month' => Order::whereNotIn('status', ['cancelled', 'pending_payment'])->where('created_at', '>=', now()->startOfMonth())->sum('total'),
                'customers' => User::where('is_admin', false)->count(),
                'products' => Product::where('is_active', true)->count(),
                'unread' => ContactMessage::where('is_read', false)->count(),
            ],
            'sources' => Order::where('created_at', '>=', now()->subDays(30))->whereNotIn('status', ['cancelled', 'pending_payment'])
                ->selectRaw("COALESCE(utm_source, 'direct') as source, COUNT(*) as orders, SUM(total) as revenue")
                ->groupBy('source')->orderByDesc('revenue')->take(8)->get(),
            'subscriberCount' => \App\Models\Subscriber::where('is_active', true)->count(),
            'newSubscribers' => \App\Models\Subscriber::where('created_at', '>=', now()->subDays(30))->count(),
            'recentOrders' => Order::latest()->take(8)->get(),
            'recentMessages' => ContactMessage::latest()->take(5)->get(),
        ]);
    }

    /* ---------- Settings ---------- */

    public function settings(Request $request)
    {
        $group = $request->query('group', 'general');
        $settings = Setting::where('group', $group)->orderBy('sort')->get();
        $razorpay = $group === 'payment' ? app(\App\Services\Razorpay::class) : null;

        return view('admin.settings', compact('group', 'settings', 'razorpay'));
    }

    public function saveSettings(Request $request)
    {
        $group = $request->input('group', 'general');
        foreach (Setting::where('group', $group)->get() as $s) {
            if (in_array($s->type, ['image', 'file'], true)) {
                if ($file = $request->file('files.'.$s->key)) {
                    $request->validate(['files.'.$s->key => 'file|max:8192|mimes:jpg,jpeg,png,gif,webp,svg,ico,avif']);
                    if ($s->value && ! preg_match('~^https?://~', $s->value)) {
                        Storage::disk('public')->delete($s->value);
                    }
                    $s->value = $file->store('settings', 'public');
                } elseif ($request->boolean('remove.'.$s->key)) {
                    $s->value = null;
                } elseif ($request->has('values.'.$s->key)) {
                    $s->value = $request->input('values.'.$s->key);
                }
            } elseif ($s->type === 'boolean') {
                $s->value = $request->boolean('values.'.$s->key) ? '1' : '0';
            } elseif ($s->type === 'secret') {
                // Blank keeps the saved secret; the "clear" box removes it.
                if ($request->boolean('remove.'.$s->key)) {
                    $s->value = null;
                } elseif (trim((string) $request->input('values.'.$s->key)) !== '') {
                    $s->value = trim((string) $request->input('values.'.$s->key));
                }
            } elseif ($s->type === 'select') {
                $options = Setting::OPTIONS[$s->key] ?? [];
                if (array_key_exists((string) $request->input('values.'.$s->key), $options)) {
                    $s->value = $request->input('values.'.$s->key);
                }
            } elseif ($request->has('values.'.$s->key)) {
                $s->value = $request->input('values.'.$s->key);
            }
            $s->save();
        }
        Setting::flush();

        if ($group === 'payment' && setting('razorpay_enabled') === '1' && ! app(\App\Services\Razorpay::class)->isConfigured()) {
            return redirect()->route('admin.settings', ['group' => $group])
                ->with('error', 'Saved, but Razorpay stays off at checkout until the Key ID and Key Secret for '.setting('razorpay_mode', 'test').' mode are filled in.');
        }

        return redirect()->route('admin.settings', ['group' => $group])->with('success', 'Settings saved.');
    }

    /** "Test connection" on Settings → Payment Gateway: calls the Razorpay API with the saved keys. */
    public function testRazorpay(\App\Services\Razorpay $razorpay)
    {
        try {
            $razorpay->ping();
        } catch (\Throwable $e) {
            return back()->with('error', 'Razorpay connection failed ('.$razorpay->mode().' mode): '.$e->getMessage());
        }

        return back()->with('success', 'Razorpay connection works in '.$razorpay->mode().' mode.');
    }

    /* ---------- Admin profile ---------- */

    public function account()
    {
        return view('admin.account');
    }

    public function saveAccount(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'current_password' => 'nullable|required_with:password|current_password',
            'password' => 'nullable|string|min:8|confirmed',
        ]);
        $user->name = $data['name'];
        $user->email = $data['email'];
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return back()->with('success', 'Account updated.');
    }
}
