const TronWeb = require('tronweb');

// 你的助记词
const mnemonic = 'taste orange silk capital marble market panda loud danger account deliver title';

try {
    // 从助记词生成账户
    const account = TronWeb.fromMnemonic(mnemonic, "m/44'/195'/0'/0/0");
    
    console.log('=================================');
    console.log('TRON 钱包信息');
    console.log('=================================');
    console.log('地址:', account.address);
    console.log('私钥:', account.privateKey);
    console.log('=================================');
    console.log('\n请将私钥复制到 .env 文件的 TRON_PLATFORM_PRIVATE_KEY 配置项');
    
} catch (error) {
    console.error('生成失败:', error.message);
}
