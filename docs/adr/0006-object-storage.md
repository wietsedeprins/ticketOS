# ADR-0006: S3-compatibele objectopslag

- **Status:** Accepted (productieprovider open, Architecture §17)
- **Datum:** 2026-12-12
- **Gerelateerd:** Architecture §2, §13; CLAUDE.md §10

## Beslissing

- De applicatie gebruikt uitsluitend de S3-API via Laravel's `s3`-disk
  (`league/flysystem-aws-s3-v3`), met `AWS_ENDPOINT` en path-style
  addressing configureerbaar. Geen provider-specifieke code.
- **Lokaal:** SeaweedFS (`chrislusf/seaweedfs`, S3-gateway op poort 8333)
  met local-only credentials uit `infra/docker/seaweedfs/s3.json`; de
  one-shot `s3-init`-service maakt de bucket `ticketos-local` aan.
  MinIO is bewust niet gekozen: MinIO publiceert sinds eind 2025 geen
  nieuwe community-Docker-images meer, dus we zouden op een verouderde
  image vastzitten.
- **Productie:** EU-provider met S3-API (bv. Scaleway, OVHcloud, Hetzner
  Object Storage, AWS eu-central-1) — keuze bij hostingbeslissing.
- Bestanden zijn privé; downloads via korte signed URLs. De lokale disk
  serveert nooit bestanden (`serve => false`).
- Paden zijn tenant-aware (`tenants/{organization_public_id}/…`) en
  bestandsnamen random (CLAUDE.md §10). Uploadvalidatie en malware
  scanning komen met de eerste uploadfeature.
- Readiness check `storage` is standaard **niet** kritiek (instelbaar via
  `HEALTH_CRITICAL_CHECKS`): API-verkeer mag doorgaan als opslag tijdelijk
  faalt.
