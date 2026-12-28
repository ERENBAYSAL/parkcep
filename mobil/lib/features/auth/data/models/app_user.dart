class AppUser {
  const AppUser({
    required this.id,
    required this.name,
    required this.email,
    required this.emailVerified,
    required this.role,
  });

  factory AppUser.fromJson(Map<String, dynamic> json) {
    return AppUser(
      id: json['id'] as int,
      name: json['name'] as String,
      email: json['email'] as String,
      emailVerified: json['email_verified'] as bool? ?? false,
      role: json['role'] as String,
    );
  }

  final int id;
  final String name;
  final String email;
  final bool emailVerified;
  final String role;

  bool get isCustomer => role == 'customer';

  String get firstName {
    final parts = name.trim().split(RegExp(r'\s+'));

    return parts.isEmpty || parts.first.isEmpty ? name : parts.first;
  }

  AppUser copyWith({bool? emailVerified}) {
    return AppUser(
      id: id,
      name: name,
      email: email,
      emailVerified: emailVerified ?? this.emailVerified,
      role: role,
    );
  }
}
