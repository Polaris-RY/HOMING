"""Two independent PHP connections compete for the last deluxe room type slot."""
import json
import subprocess
import sys
import uuid
from pathlib import Path

php = sys.argv[1]
worker = str(Path(__file__).with_name('inventory_worker.php'))
prefix = 'parallel-' + uuid.uuid4().hex
jobs = [subprocess.Popen([php, '-d', 'xdebug.mode=off', worker, prefix + str(i)],
                         stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) for i in range(2)]
results = []
for job in jobs:
    out, err = job.communicate(timeout=30)
    if job.returncode != 0:
        raise RuntimeError(err or out)
    results.append(json.loads(out))
try:
    assert sorted(r['status'] for r in results) == [201, 409], results
    print('PASS two processes: one reservation accepted, one rejected (no oversell)')
finally:
    for result in results:
        if 'order_id' in result:
            subprocess.run([php, '-d', 'xdebug.mode=off', worker, 'cancel', str(result['order_id'])], check=True)
