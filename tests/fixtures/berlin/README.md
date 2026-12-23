# Berlin live captures

Captured 2026-12-23 from `ghcr.io/project-osrm/osrm-backend:v6.0.0` using `/opt/car.lua` and MLD. The JSON files are the responses to the corresponding [examples](../../../examples). For a smaller binary fixture, `tile.mvt` uses `/tile/v1/driving/tile(35205,21493,16).mvt` instead of the example's zoom 13 tile.

Source: [Geofabrik Berlin extract](https://download.geofabrik.de/europe/germany/berlin/berlin-261222.osm.pbf), verified MD5 `f2fb08ac59e96a86c8144c6ed4bd5a63`. Map data © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright), ODbL 1.0.

The local container `phposrm-berlin` serves `http://127.0.0.1:5000` from Docker volume `phposrm-berlin-261222`. Use `docker stop phposrm-berlin` and `docker start phposrm-berlin` to stop and resume it.
