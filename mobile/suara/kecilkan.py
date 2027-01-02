# Supertonic 3 (Supertone Inc., OpenRAIL-M) diperkecil: konvolusi titik (kernel 1) menjadi MatMul, lalu bobot MatMul/Gather menjadi int8.
import onnx,sys,os,numpy as np
from onnx import numpy_helper as nh, helper as H
from onnxruntime.quantization import quantize_dynamic,QuantType
os.makedirs('int8',exist_ok=True)
def jalan(n):
    m=onnx.load(f'asli/{n}.onnx'); g=m.graph; w={i.name:i for i in g.initializer}
    c={x.output[0]:x for x in g.node if x.op_type=='Constant'}
    out=[];k=0;sisa=[]
    for x in g.node:
        a={t.name:H.get_attribute_value(t) for t in x.attribute}
        if x.op_type=='Conv' and x.input[1] in w:
            W=nh.to_array(w[x.input[1]])
            if W.ndim==3 and W.shape[2]==1 and a.get('group',1)==1 and list(a.get('strides',[1]))==[1] and sum(a.get('pads',[0,0]))==0:
                p=f'pw{k}';k+=1
                g.initializer.append(nh.from_array(np.ascontiguousarray(W[:,:,0].T),p+'_w'))
                out.append(H.make_node('Transpose',[x.input[0]],[p+'_a'],p+'_ta',perm=[0,2,1]))
                out.append(H.make_node('MatMul',[p+'_a',p+'_w'],[p+'_b'],p+'_mm')); last=p+'_b'
                if len(x.input)>2:
                    out.append(H.make_node('Add',[last,x.input[2]],[p+'_c'],p+'_add')); last=p+'_c'
                out.append(H.make_node('Transpose',[last],[x.output[0]],p+'_tb',perm=[0,2,1])); continue
            if W.nbytes>2e5: sisa.append((W.shape,a.get('group')))
        out.append(x)
    del g.node[:]; g.node.extend(out)
    dipakai={i for x in g.node for i in x.input}
    keep=[i for i in g.initializer if i.name in dipakai]; del g.initializer[:]; g.initializer.extend(keep)
    del g.value_info[:]
    onnx.save(m,f'int8/{n}.fp.onnx')
    quantize_dynamic(f'int8/{n}.fp.onnx',f'int8/{n}.onnx',op_types_to_quantize=['MatMul','Gather'],per_channel=True,weight_type=QuantType.QInt8)
    print(n,'titik',k,'sisa conv besar',sisa,round(os.path.getsize(f'int8/{n}.onnx')/1e6,1),'MB',flush=True)
for n in sys.argv[1:]: jalan(n)
# Konvolusi besar yang tersisa disimpan int8 dan dikembalikan ke float saat dipakai: unduhan lebih kecil, suara sama.
for n in sys.argv[1:]:
    p=f'int8/{n}.onnx'; m=onnx.load(p); g=m.graph; w={i.name:i for i in g.initializer}; baru=[]
    for x in list(g.node):
        if x.op_type=='Conv' and x.input[1] in w and w[x.input[1]].data_type==1:
            W=nh.to_array(w[x.input[1]])
            if W.nbytes<2e5: continue
            s=np.maximum(np.abs(W).reshape(W.shape[0],-1).max(1),1e-9)/127; q=np.clip(np.round(W/s.reshape(-1,1,1)),-127,127).astype(np.int8); a=x.input[1]
            g.initializer.remove(w[a]); g.initializer.extend([nh.from_array(q,a+'_i8'),nh.from_array(s.astype(np.float32),a+'_s'),nh.from_array(np.zeros(W.shape[0],np.int8),a+'_z')])
            baru.append(H.make_node('DequantizeLinear',[a+'_i8',a+'_s',a+'_z'],[a],axis=0))
    if baru:
        semua=baru+list(g.node); del g.node[:]; g.node.extend(semua); onnx.save(m,p); print(n,'akhir',round(os.path.getsize(p)/1e6,1),'MB')
