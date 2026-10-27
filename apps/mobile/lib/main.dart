import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

void main() {
  runApp(const ProviderScope(child: HomeCareApp()));
}

class HomeCareApp extends StatelessWidget {
  const HomeCareApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp.router(
      title: 'HomeCare Egypt',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xFF1267B2),
          primary: const Color(0xFF1267B2),
          error: const Color(0xFFE64255),
          surface: const Color(0xFFF5F9FC),
        ),
        fontFamily: 'IBM Plex Sans',
        scaffoldBackgroundColor: const Color(0xFFF5F9FC),
        useMaterial3: true,
      ),
      routerConfig: GoRouter(
        routes: [
          GoRoute(path: '/', builder: (_, __) => const HomeScreen()),
          GoRoute(path: '/login', builder: (_, __) => const LoginScreen()),
          GoRoute(path: '/provider', builder: (_, __) => const ProviderModeScreen()),
          GoRoute(path: '/sos', builder: (_, __) => const SosScreen()),
        ],
      ),
    );
  }
}

class HomeScreen extends StatelessWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('هوم كير مصر'),
        actions: [TextButton(onPressed: () => context.push('/login'), child: const Text('دخول'))],
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const SizedBox(height: 18),
          Text('رعاية طبية في بيتك، من ممارسين موثقين', style: Theme.of(context).textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.bold)),
          const SizedBox(height: 12),
          const Text('اختر الخدمة والمريض والعنوان. لا يبدأ الوقت إلا بعد تأكيد وصول الممارس من الطرفين.'),
          const SizedBox(height: 24),
          FilledButton(onPressed: () {}, child: const Text('اطلب ممارسًا الآن')),
          const SizedBox(height: 12),
          OutlinedButton(onPressed: () {}, child: const Text('تصفح الخدمات')),
          const SizedBox(height: 40),
          const _TrustCard(),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        destinations: const [
          NavigationDestination(icon: Icon(Icons.home_outlined), label: 'الرئيسية'),
          NavigationDestination(icon: Icon(Icons.calendar_today_outlined), label: 'زياراتي'),
          NavigationDestination(icon: Icon(Icons.person_outline), label: 'حسابي'),
        ],
        selectedIndex: 0,
        onDestinationSelected: (_) {},
      ),
    );
  }
}

class _TrustCard extends StatelessWidget {
  const _TrustCard();

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: const [
          Text('السلامة أولًا', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18)),
          SizedBox(height: 8),
          Text('الموقع وحده لا يبدأ المحاسبة. الاستغاثة تصل لغرفة العمليات عند الاتصال، وليست بديلًا عن الطوارئ الرسمية.'),
        ]),
      ),
    );
  }
}

class LoginScreen extends StatelessWidget {
  const LoginScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('تسجيل الدخول')),
      body: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          const TextField(decoration: InputDecoration(labelText: 'رقم الهاتف', hintText: '01012345678')),
          const SizedBox(height: 16),
          FilledButton(onPressed: () {}, child: const Text('إرسال رمز التحقق')),
        ]),
      ),
    );
  }
}

class ProviderModeScreen extends StatelessWidget {
  const ProviderModeScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('وضع الممارس')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Card(child: ListTile(leading: const Icon(Icons.verified_outlined), title: const Text('حالة الاعتماد'), subtitle: const Text('يبدأ الملف قيد المراجعة'))),
        Card(child: ListTile(leading: const Icon(Icons.location_on_outlined), title: const Text('التواجد'), subtitle: const Text('الموقع الحديث مطلوب للمطابقة الفورية'))),
        Card(child: ListTile(leading: const Icon(Icons.account_balance_wallet_outlined), title: const Text('المستحقات'), subtitle: const Text('تُحسب من الدفتر الفعلي'))),
      ]),
    );
  }
}

class SosScreen extends StatelessWidget {
  const SosScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('SOS')),
      body: Center(child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
        const Text('اضغط مطولًا لمدة 3 ثوانٍ', style: TextStyle(fontWeight: FontWeight.bold)),
        const SizedBox(height: 24),
        GestureDetector(
          onLongPress: () {},
          child: Container(width: 150, height: 150, decoration: const BoxDecoration(color: Color(0xFFE64255), shape: BoxShape.circle), child: const Center(child: Text('SOS', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)))),
        const SizedBox(height: 24),
        const Text('هذه ليست خدمة إسعاف. استخدم أرقام الطوارئ الرسمية عند الحاجة.'),
      ])),
    );
  }
}
