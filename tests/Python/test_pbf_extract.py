"""Only synthetic, temporary PBF files; never downloads or imports regional data."""
import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

import osmium


ROOT = Path(__file__).resolve().parents[2]


class PbfExtractionTest(unittest.TestCase):
    def test_nodes_way_centers_and_assembled_relation_keep_identity(self):
        with tempfile.TemporaryDirectory() as directory:
            directory = Path(directory)
            pbf = directory / "fixture.osm.pbf"
            with osmium.SimpleWriter(str(pbf)) as writer:
                for obj in osmium.FileProcessor(str(ROOT / "tests/Fixtures/osm-pbf.osm")):
                    writer.add(obj)
            config = directory / "config.json"
            config.write_text(json.dumps({"bounds": [26, 80, 31, 89], "categories": {
                "museums": {"match": {"tourism": ["museum"]}},
                "parks": {"match": {"leisure": ["park"]}}
            }}), encoding="utf-8")
            output = directory / "stream.ndjson"
            result = subprocess.run([sys.executable, str(ROOT / "scripts/osm/extract.py"), str(pbf), str(output), str(config)], capture_output=True, text=True)
            self.assertEqual(0, result.returncode, result.stderr)
            # Match PHP's cleanup after libosmium's Windows process has exited.
            Path(str(output) + ".locations").unlink(missing_ok=True)
            rows = [json.loads(line) for line in output.read_text(encoding="utf-8").splitlines()]
            self.assertEqual("header", rows[0]["kind"])
            self.assertEqual("footer", rows[-1]["kind"])
            self.assertEqual(1, rows[-1]["counts"]["unsupported_relation"])
            self.assertEqual(0, rows[-1]["counts"]["invalid_geometry"])
            pois = {(row["element"]["type"], row["element"]["id"]): row["element"] for row in rows if row["kind"] == "poi"}
            self.assertEqual({("node", 2), ("way", 10), ("relation", 20)}, set(pois))
            self.assertAlmostEqual(27.715, pois[("way", 10)]["center"]["lat"])
            self.assertAlmostEqual(85.315, pois[("relation", 20)]["center"]["lon"])
            self.assertFalse(Path(str(output) + ".part").exists())
            self.assertFalse(Path(str(output) + ".locations").exists())


if __name__ == "__main__":
    unittest.main()
