import '../../../../core/utils/formatters.dart';

class Vehicle {
  const Vehicle({
    required this.id,
    required this.plate,
    required this.plateFormatted,
    this.brand,
    this.model,
    this.color,
  });

  factory Vehicle.fromJson(Map<String, dynamic> json) {
    final plate = json['plate'] as String;

    return Vehicle(
      id: json['id'] as int,
      plate: plate,
      plateFormatted: (json['plate_formatted'] as String?) ?? Formatters.plate(plate),
      brand: _clean(json['brand']),
      model: _clean(json['model']),
      color: _clean(json['color']),
    );
  }

  final int id;
  final String plate;
  final String plateFormatted;
  final String? brand;
  final String? model;
  final String? color;

  /// "Renault · Clio · Beyaz"
  String get description => [brand, model, color].whereType<String>().join(' · ');

  static String? _clean(Object? value) {
    final text = value is String ? value.trim() : '';

    return text.isEmpty ? null : text;
  }
}
