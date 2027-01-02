# Menyusun public/reader-app/suara dari hasil kecilkan.py. Pakai: python pasang.py <folder kerja> <folder tujuan>
import json,sys,shutil,os,numpy as np
D,P=sys.argv[1:]
for a,b in {'duration_predictor':'durasi','text_encoder':'teks','vector_estimator':'vektor'}.items(): shutil.copy(f'{D}/int8/{a}.onnx',f'{P}/{b}.onnx')
shutil.copy(f'{D}/bobot8/vocoder.onnx',f'{P}/vokoder2.onnx')
for a,b in {'F1':'wanita','M1':'pria'}.items():
    j=json.load(open(f'{D}/asli/{a}.json'))
    assert j['style_ttl']['dims']==[1,50,256] and j['style_dp']['dims']==[1,8,16]
    np.concatenate([np.array(j[k]['data'],'<f4').ravel() for k in('style_ttl','style_dp')]).tofile(f'{P}/{b}.bin')
shutil.copy(f'{D}/asli/unicode_indexer.json',f'{P}/huruf.json')
o=f'{D}/web/node_modules/onnxruntime-web/dist'
for a,b in {'ort.wasm.min.mjs':'ort.js','ort-wasm-simd-threaded.mjs':'ort-benang.js','ort-wasm-simd-threaded.wasm':'ort.wasm'}.items(): shutil.copy(f'{o}/{a}',f'{P}/{b}')
ket='''Suara narator aplikasi bukudigi

Dibuat oleh komputer dengan model Supertonic 3, Copyright (c) 2026 Supertone Inc.
Model berlisensi BigScience Open RAIL-M (teks lengkap di bawah).
PERUBAHAN: berkas model diperkecil menjadi 8-bit oleh bukudigi.com; berkas suara diubah ke bentuk biner.
Dengan memakai narator, kamu terikat pada batasan pemakaian di paragraf 5 dan Lampiran A (Attachment A) lisensi ini.
Mesin: ONNX Runtime, Copyright (c) Microsoft Corporation, lisensi MIT.
Contoh kode Supertonic: Copyright (c) 2026 Supertone Inc., lisensi MIT.

----------------------------------------------------------------------

'''
open(f'{P}/LISENSI.txt','w',encoding='utf-8').write(ket+open(f'{D}/asli/LICENSE',encoding='utf-8').read())
f=[x for x in sorted(os.listdir(P)) if x.endswith(('.onnx','.bin','.json','.wasm')) and not x.startswith('daftar') and x!='vokoder.onnx']
json.dump({x:os.path.getsize(f'{P}/{x}') for x in f},open(f'{P}/daftar2.json','w'))
