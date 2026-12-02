"""Stream a regional OSM snapshot into the PHP importer's private NDJSON format."""
import argparse
import json
import sys
from pathlib import Path

import osmium


class Extractor(osmium.SimpleHandler):
    def __init__(self, output, categories, bounds):
        super().__init__()
        self.output = output
        self.categories = categories
        self.bounds = bounds
        self.pending_relations = set()
        self.counts = {"locality": 0, "poi": 0, "invalid_geometry": 0, "unsupported_relation": 0}

    def matches(self, tags):
        return any(key in tags and ("*" in values or tags[key] in values)
                   for category in self.categories.values()
                   for key, values in category["match"].items())

    def emit(self, kind, obj, osm_type, osm_id, lat, lon, tags):
        south, west, north, east = self.bounds
        if not (south <= lat <= north and west <= lon <= east):
            return
        element = {"type": osm_type, "id": osm_id, "tags": tags,
                   "version": obj.version, "timestamp": str(obj.timestamp)}
        if osm_type == "node":
            element.update(lat=lat, lon=lon)
        else:
            element["center"] = {"lat": lat, "lon": lon}
        self.output.write(json.dumps({"kind": kind, "element": element}, ensure_ascii=False) + "\n")
        self.counts[kind] += 1

    def node(self, obj):
        tags = dict(obj.tags)
        if not obj.location.valid():
            return
        if tags.get("place") in ("city", "town", "village") and (tags.get("name") or tags.get("name:en")):
            self.emit("locality", obj, "node", obj.id, obj.location.lat, obj.location.lon, tags)
        if self.matches(tags):
            self.emit("poi", obj, "node", obj.id, obj.location.lat, obj.location.lon, tags)

    def way(self, obj):
        tags = dict(obj.tags)
        if not self.matches(tags):
            return
        try:
            points = [(node.lat, node.lon) for node in obj.nodes]
            if not points:
                raise ValueError("empty way")
            # Bounding-box midpoint is approximate; never represented as an entrance.
            lat = (min(p[0] for p in points) + max(p[0] for p in points)) / 2
            lon = (min(p[1] for p in points) + max(p[1] for p in points)) / 2
            self.emit("poi", obj, "way", obj.id, lat, lon, tags)
        except (osmium.InvalidLocationError, ValueError):
            self.counts["invalid_geometry"] += 1

    def relation(self, obj):
        if self.matches(dict(obj.tags)):
            if obj.tags.get("type") not in ("multipolygon", "boundary"):
                self.counts["unsupported_relation"] += 1
            else:
                self.pending_relations.add(obj.id)

    def area(self, obj):
        # Ways were emitted above. Only relations need the assembled area path.
        if obj.from_way() or not self.matches(dict(obj.tags)):
            return
        points = [(node.lat, node.lon) for ring in obj.outer_rings() for node in ring]
        if not points:
            self.counts["invalid_geometry"] += 1
            return
        self.emit("poi", obj, "relation", obj.orig_id(),
                  (min(p[0] for p in points) + max(p[0] for p in points)) / 2,
                  (min(p[1] for p in points) + max(p[1] for p in points)) / 2, dict(obj.tags))
        self.pending_relations.discard(obj.orig_id())


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("input")
    parser.add_argument("output")
    parser.add_argument("config")
    args = parser.parse_args()
    config = json.loads(Path(args.config).read_text(encoding="utf-8"))
    partial = Path(args.output + ".part")
    index = Path(args.output + ".locations")
    try:
        with partial.open("w", encoding="utf-8", newline="\n") as output:
            output.write(json.dumps({"kind": "header", "format": 1}) + "\n")
            handler = Extractor(output, config["categories"], config["bounds"])
            handler.apply_file(args.input, locations=True, idx="sparse_file_array," + str(index))
            handler.counts["invalid_geometry"] += len(handler.pending_relations)
            with osmium.io.Reader(args.input) as reader:
                timestamp = reader.header().get("osmosis_replication_timestamp")
            output.write(json.dumps({"kind": "footer", "counts": handler.counts, "source_timestamp": timestamp or None}) + "\n")
        partial.replace(args.output)
        print(json.dumps(handler.counts))
    finally:
        # The helper owns only this exact temporary index path.
        try:
            index.unlink(missing_ok=True)
        except PermissionError:
            # On Windows libosmium retains the mapping until process exit.
            # The PHP parent removes this exact file after the child exits.
            pass


if __name__ == "__main__":
    main()
