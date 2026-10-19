#!/usr/bin/env python3
"""Check files selected by Git without printing any matched secret."""
from pathlib import Path
import re, subprocess, sys
paths=subprocess.check_output(['git','ls-files','--cached','--others','--exclude-standard','-z']).decode().split('\0')
patterns=[rb'-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----',rb'\bgh[pousr]_[A-Za-z0-9]{30,}',rb'\bgithub_pat_[A-Za-z0-9_]{40,}',rb'\bsk-[A-Za-z0-9_-]{35,}']
bad=[]
for name in paths:
 if not name or name=='var/.gitkeep':continue
 p=Path(name)
 if name in ['.env','.env.local'] or name.startswith(('vendor/','node_modules/','var/','oidc/vendor/','oidc/var/')):bad.append(name);continue
 if p.is_file() and p.suffix not in ['.png','.webp','.ico','.pdf'] and any(re.search(pattern,p.read_bytes()) for pattern in patterns):bad.append(name)
if bad:
 print('Revisar possíveis segredos nos arquivos:',', '.join(sorted(set(bad))));sys.exit(1)
print('Nenhum segredo reconhecível ou arquivo de runtime selecionado para o commit.')
