/// Aracı teslim alabilecek kişi.
class AuthorizedPickup {
  const AuthorizedPickup({
    required this.id,
    required this.name,
    this.phone,
    this.relation,
    this.plate,
    this.validUntil,
  });

  factory AuthorizedPickup.fromJson(Map<String, dynamic> json) {
    final vehicle = json['vehicle'] as Map<String, dynamic>?;
    final validUntil = json['valid_until'] as String?;

    return AuthorizedPickup(
      id: json['id'] as int,
      name: json['name'] as String,
      phone: json['phone'] as String?,
      relation: json['relation'] as String?,
      plate: vehicle?['plate_formatted'] as String?,
      validUntil: validUntil == null ? null : DateTime.parse(validUntil),
    );
  }

  final int id;
  final String name;
  final String? phone;
  final String? relation;

  /// null ise müşterinin bütün araçları için geçerlidir.
  final String? plate;

  /// null ise süresizdir.
  final DateTime? validUntil;
}
