"""Populate only the three pinned test model fixtures; verify Git blob IDs."""
from pathlib import Path
import hashlib, json, urllib.request
root = Path(__file__).resolve().parent
manifest=json.loads((root.parent/'eservice-webp-optimizer/assets/models.json').read_text())
dest=root/'fixtures/models'
dest.mkdir(parents=True,exist_ok=True)
for lang in ('ita','eng','deu'):
    item=manifest['models'][lang]
    path=dest/(lang+'.traineddata')
    def valid(data):
        return len(data)==item['size'] and hashlib.sha1(f'blob {len(data)}\0'.encode()+data).hexdigest()==item['blob']
    if path.exists() and valid(path.read_bytes()):
        print(lang,'already verified');continue
    url=f"https://raw.githubusercontent.com/tesseract-ocr/tessdata_fast/{manifest['revision']}/{item['path']}"
    with urllib.request.urlopen(url,timeout=90) as response:
        data=response.read(item['size']+1)
    if not valid(data): raise RuntimeError('Model integrity mismatch: '+lang)
    path.write_bytes(data)
    print(lang,'verified')
