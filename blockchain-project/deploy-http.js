const { TronWeb } = require('tronweb');
const https = require('https');
const fs = require('fs');
const path = require('path');

const PRIVATE_KEY = '73C7A94AD06253416AEF2FE6EACC1755282B7843371FE9C54D04464B2DCE5C7E';
const API_HOST = 'api.shasta.trongrid.io';

const USDT_ADDRESS           = 'TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs';
const PLATFORM_ADDRESS       = 'TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3';
const CHANNEL_ADDRESS        = 'TQx9g8phwC9d7oztbLv6pXtPTevaL9ZKn3';
const BUSINESS_ADDRESS       = 'TBYJSkjaGfdiqLNx2MPAdi5mHapsWBhtCw';
const FOREX_PLATFORM_ADDRESS = 'TNbaoFAE9FJJn79k8KuVarrRSmbgtReqyz';

function httpPost(apiPath, body, retries = 5) {
    return new Promise((resolve, reject) => {
        function attempt(n) {
            const postData = JSON.stringify(body);
            const options = {
                hostname: API_HOST, port: 443, path: apiPath, method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(postData) },
                timeout: 30000
            };
            const req = https.request(options, (res) => {
                let data = '';
                res.on('data', c => data += c);
                res.on('end', () => {
                    try { resolve(JSON.parse(data)); }
                    catch (e) { reject(new Error('Parse error: ' + data.substring(0, 200))); }
                });
            });
            req.on('error', (e) => {
                if (n < retries) {
                    console.log('  网络重试 ' + (n + 1) + '/' + retries + ': ' + e.message);
                    setTimeout(() => attempt(n + 1), 3000 + Math.random() * 2000);
                } else reject(e);
            });
            req.on('timeout', () => {
                req.destroy();
                if (n < retries) {
                    console.log('  超时重试 ' + (n + 1) + '/' + retries);
                    setTimeout(() => attempt(n + 1), 3000 + Math.random() * 2000);
                } else reject(new Error('Timeout after ' + retries + ' retries'));
            });
            req.write(postData);
            req.end();
        }
        attempt(0);
    });
}

function httpGet(urlPath, retries = 5) {
    return new Promise((resolve, reject) => {
        function attempt(n) {
            https.get('https://' + API_HOST + urlPath, {
                headers: { 'Accept': 'application/json' }, timeout: 15000
            }, (res) => {
                let d = '';
                res.on('data', c => d += c);
                res.on('end', () => {
                    try { resolve(JSON.parse(d)); } catch(e) { reject(e); }
                });
            }).on('error', (e) => {
                if (n < retries) {
                    setTimeout(() => attempt(n + 1), 3000);
                } else reject(e);
            });
        }
        attempt(0);
    });
}

async function deploy() {
    console.log('╔═══════════════════════════════════════════════════════╗');
    console.log('║  OXPAY Escrow — HTTP 模式部署到 Shasta 测试网        ║');
    console.log('╚═══════════════════════════════════════════════════════╝\n');

    const tronWeb = new TronWeb({ fullHost: 'https://' + API_HOST, privateKey: PRIVATE_KEY });
    const deployer = tronWeb.address.fromPrivateKey(PRIVATE_KEY);
    const deployerHex = tronWeb.address.toHex(deployer);
    console.log('部署地址:', deployer);
    console.log('Hex:', deployerHex, '\n');

    // 查余额
    console.log('[1/4] 查询余额...');
    try {
        const acc = await httpGet('/v1/accounts/' + deployer);
        if (acc.data && acc.data.length > 0) {
            console.log('  TRX:', (acc.data[0].balance || 0) / 1e6, 'TRX');
        }
    } catch(e) {
        console.log('  查询失败，继续...');
    }

    // 读取编译产物
    const abi = JSON.parse(fs.readFileSync(path.join(__dirname, 'build', 'OXPAYEscrow.abi.json'), 'utf8'));
    const bytecode = fs.readFileSync(path.join(__dirname, 'build', 'OXPAYEscrow.bin'), 'utf8').trim();

    // 编码构造函数参数
    const params = tronWeb.utils.abi.encodeParams(
        ['address', 'address', 'address', 'address', 'address'],
        [
            tronWeb.address.toHex(USDT_ADDRESS).replace(/^41/, '0x'),
            tronWeb.address.toHex(PLATFORM_ADDRESS).replace(/^41/, '0x'),
            tronWeb.address.toHex(CHANNEL_ADDRESS).replace(/^41/, '0x'),
            tronWeb.address.toHex(BUSINESS_ADDRESS).replace(/^41/, '0x'),
            tronWeb.address.toHex(FOREX_PLATFORM_ADDRESS).replace(/^41/, '0x')
        ]
    );

    const fullBytecode = bytecode + params.replace(/^0x/, '');

    // 构建交易
    console.log('[2/4] 构建部署交易...');
    const txBody = {
        owner_address: deployerHex,
        new_contract: {
            origin_address: deployerHex,
            abi: { entrys: abi },
            bytecode: fullBytecode,
            call_value: 0,
            consume_user_resource_percent: 100,
            origin_energy_limit: 10000000,
            name: 'OXPAYEscrow'
        },
        fee_limit: 1500000000
    };

    const txResult = await httpPost('/wallet/deploycontract', txBody);
    if (txResult.Error || txResult.error) {
        console.error('❌ 构建交易失败:', txResult.Error || txResult.error);
        return;
    }

    console.log('  交易构建成功');

    // 签名
    console.log('[3/4] 签名交易...');
    const signedTx = tronWeb.utils.crypto.signTransaction(PRIVATE_KEY, txResult);
    txResult.signature = [signedTx];

    // 广播
    console.log('[4/4] 广播交易...');
    const broadcast = await httpPost('/wallet/broadcasttransaction', txResult);

    if (broadcast.result) {
        const txid = txResult.txID;
        console.log('\n  ⏳ 交易已广播! txid:', txid);

        // 等待确认
        let contractAddress = '';
        for (let i = 0; i < 15; i++) {
            await new Promise(r => setTimeout(r, 5000));
            try {
                const info = await httpPost('/walletsolidity/gettransactioninfobyid', { value: txid });
                if (info && info.contract_address) {
                    contractAddress = tronWeb.address.fromHex(info.contract_address);
                    break;
                }
                if (info && info.receipt && info.receipt.result === 'OUT_OF_ENERGY') {
                    console.error('\n❌ Energy 不足！需要更多 TRX 或质押 Energy');
                    return;
                }
            } catch(e) {}
            console.log('  等待确认... (' + ((i+1)*5) + 's)');
        }

        if (contractAddress) {
            console.log('\n╔═══════════════════════════════════════════════════════╗');
            console.log('║  ✅  合约部署成功！                                    ║');
            console.log('╚═══════════════════════════════════════════════════════╝\n');
            console.log('  合约地址:  ', contractAddress);
            console.log('  交易哈希:  ', txid);
            console.log('  浏览器:    ', 'https://shasta.tronscan.org/#/contract/' + contractAddress);
            console.log('\n  .env.docker 配置：');
            console.log('  TRON_ESCROW_ADDRESS=' + contractAddress);
            console.log('  TRON_PLATFORM_ADDRESS=' + deployer);
            console.log('  TRON_PLATFORM_PRIVATE_KEY=' + PRIVATE_KEY);
        } else {
            console.log('\n  交易已提交，确认超时。请手动查看:');
            console.log('  https://shasta.tronscan.org/#/transaction/' + txid);
        }
    } else {
        console.error('❌ 广播失败:', JSON.stringify(broadcast));
    }
}

deploy().catch(e => console.error('Fatal:', e.message));
